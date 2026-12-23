<?php

namespace Combodo\iTop\HybridAuth\Test;

use Combodo\iTop\HybridAuth\Config;
use Combodo\iTop\HybridAuth\HybridAuthLoginExtension;
use Combodo\iTop\HybridAuth\Service\ProvisioningService;
use Combodo\iTop\HybridAuth\Test\Provider\ServiceProviderMock;
use Combodo\iTop\Test\UnitTest\ItopDataTestCase;
use Dict;
use Exception;
use Hybridauth\User\Profile;
use LoginWebPage;
use MetaModel;
use Person;
use UserExternal;
use utils;

/**
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 * @backupGlobals disabled
 * @group use-classical-profiles
 *
 */
class HybridAuthLoginExtensionTest extends ItopDataTestCase
{
	public const USE_TRANSACTION = true;

	protected $sEmail;
	protected $sProvisionedUserPersonEmail;

	protected ?\UserExternal $oUser;
	protected $oOrg;
	protected $sLoginMode;
	protected $sUniqId;

	protected function setUp(): void
	{
		parent::setUp();

		$this->RequireOnceItopFile('env-production/combodo-hybridauth/vendor/autoload.php');
		$this->RequireOnceUnitTestFile('Provider/ServiceProviderMock.php');
		$this->BackupConfiguration();
		Config::$oConfig = new \Config();

		$_SESSION = [];

		//no provisioning
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_user', false);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_contact', false);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'refresh_existing_user', false);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'refresh_existing_contact', false);
		$this->SaveItopConfFile();
	}

	protected function tearDown(): void
	{
		ProvisioningService::SetInstance(null);
		if (is_file(ServiceProviderMock::GetFileConfPath())) {
			unlink(ServiceProviderMock::GetFileConfPath());
		}
		parent::tearDown();
		$_SESSION = [];
	}

	protected function InitSSOLoginMode()
	{
		$sSsoMode = 'ServiceProviderMock';
		Config::$oConfig->SetAllowedLoginTypes(['form', "hybridauth-$sSsoMode"]);

		$aServiceProviderConf = [
			"$sSsoMode" => [
				'adapter' => 'Combodo\iTop\HybridAuth\Test\Provider\ServiceProviderMock',
				'keys' => [
					'id' => 'ID',
					'secret' => 'SECRET',
				],
				'enabled' => true,
			],
		];
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'providers', $aServiceProviderConf);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'oauth_test_class_path', __DIR__.'/Provider/ServiceProviderMock.php');
	}

	public function testOnCheckCredentialsnNoSSOConfigured()
	{
		Config::$oConfig->SetAllowedLoginTypes(['form']);

		$iErroCode = 666;
		self::assertEquals(LoginWebPage::LOGIN_FSM_CONTINUE, $this->InvokeNonPublicMethod(HybridAuthLoginExtension::class, 'OnCheckCredentials', new HybridAuthLoginExtension(), [&$iErroCode]));

		self::assertEquals(666, $iErroCode);
	}

	public function testOnCheckCredentialsWithSSO_WithoutAuthUserInSession()
	{
		$this->InitSSOLoginMode();
		$_SESSION = [
			'login_mode' => "hybridauth-ServiceProviderMock",
		];
		$iErroCode = 666;
		self::assertEquals(LoginWebPage::LOGIN_FSM_ERROR, $this->InvokeNonPublicMethod(HybridAuthLoginExtension::class, 'OnCheckCredentials', new HybridAuthLoginExtension(), [&$iErroCode]));

		self::assertEquals(LoginWebPage::EXIT_CODE_WRONGCREDENTIALS, $iErroCode);
	}

	public function testOnCheckCredentialsWithSSO_NoProvisioningWhenNoUserAndNoCreationConfigured()
	{
		$this->InitSSOLoginMode();
		$_SESSION = [
			'login_mode' => "hybridauth-ServiceProviderMock",
			'auth_user' => "gabu@shadok.fr",
		];

		$this->GivenProvisioningService()->expects(self::never())->method('DoProvisioning');

		$iErroCode = 666;
		self::assertEquals(LoginWebPage::LOGIN_FSM_CONTINUE, $this->InvokeNonPublicMethod(HybridAuthLoginExtension::class, 'OnCheckCredentials', new HybridAuthLoginExtension(), [&$iErroCode]));
		self::assertEquals(666, $iErroCode);
	}

	public function testOnCheckCredentialsWithSSO_NoUserAndCreationConfigured()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_user', true);
		$this->InitSSOLoginMode();
		$sLogin = "gabu@shadok.fr";
		$_SESSION = [
			'login_mode' => "hybridauth-ServiceProviderMock",
			'auth_user' => $sLogin,
		];

		$aData = ['email' => $sLogin];
		file_put_contents(ServiceProviderMock::GetFileConfPath(), json_encode($aData));

		$oExpectedProfile = new Profile();
		$oExpectedProfile->email = $sLogin;
		$this->GivenProvisioningService()->expects(self::once())->method('DoProvisioning')->with("hybridauth-ServiceProviderMock", $sLogin, $oExpectedProfile);

		$iErroCode = 666;
		self::assertEquals(LoginWebPage::LOGIN_FSM_CONTINUE, $this->InvokeNonPublicMethod(HybridAuthLoginExtension::class, 'OnCheckCredentials', new HybridAuthLoginExtension(), [&$iErroCode]));
		self::assertEquals(666, $iErroCode);
	}

	public function testOnCheckCredentialsWithSSO_NoProvisioningWhenUserExistsAndNoSynchroConfigured()
	{
		$this->InitSSOLoginMode();
		$sLogin = "gabu".uniqid().'@shadok.;fr';
		$_SESSION = [
			'login_mode' => "hybridauth-ServiceProviderMock",
			'auth_user' => $sLogin,
		];

		$aData = ['email' => $sLogin];
		file_put_contents(ServiceProviderMock::GetFileConfPath(), json_encode($aData));

		$this->CreateUserExternal($sLogin);

		$this->GivenProvisioningService()->expects(self::never())->method('DoProvisioning');

		$iErroCode = 666;
		self::assertEquals(LoginWebPage::LOGIN_FSM_CONTINUE, $this->InvokeNonPublicMethod(HybridAuthLoginExtension::class, 'OnCheckCredentials', new HybridAuthLoginExtension(), [&$iErroCode]));
		self::assertEquals(666, $iErroCode);
	}

	public static function SynchroConfiguredProvider()
	{
		return [
			'both' => ['options' => ['refresh_existing_user','refresh_existing_contact']],
			'refresh_existing_user' => ['options' => ['refresh_existing_user']],
			'refresh_existing_contact' => ['options' => ['refresh_existing_contact']],
		];
	}

	/**
	 * @dataProvider SynchroConfiguredProvider
	 */
	public function testOnCheckCredentialsWithSSO_UserExistsAndSynchroConfigured($aOptions)
	{
		foreach ($aOptions as $sOption) {
			Config::$oConfig->SetModuleSetting('combodo-hybridauth', $sOption, true);
		}

		$this->InitSSOLoginMode();
		$sLogin = "gabu".uniqid().'@shadok.fr';
		$_SESSION = [
			'login_mode' => "hybridauth-ServiceProviderMock",
			'auth_user' => $sLogin,
		];

		$this->CreateUserExternal($sLogin);

		$aData = ['email' => $sLogin];
		file_put_contents(ServiceProviderMock::GetFileConfPath(), json_encode($aData));

		$oExpectedProfile = new Profile();
		$oExpectedProfile->email = $sLogin;
		$this->GivenProvisioningService()->expects(self::once())->method('DoProvisioning')->with("hybridauth-ServiceProviderMock", $sLogin, $oExpectedProfile);

		$iErroCode = 666;
		self::assertEquals(LoginWebPage::LOGIN_FSM_CONTINUE, $this->InvokeNonPublicMethod(HybridAuthLoginExtension::class, 'OnCheckCredentials', new HybridAuthLoginExtension(), [&$iErroCode]));
		self::assertEquals(666, $iErroCode);
	}

	public function testOnCheckCredentialsWithSSO_Unauthorized()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_user', true);
		$this->InitSSOLoginMode();
		$sLogin = "gabu@shadok.fr";
		$_SESSION = [
			'login_mode' => "hybridauth-ServiceProviderMock",
			'auth_user' => $sLogin,
		];

		$aData = ['authenticate_exception' => "Unauthorized IDP response error"];
		file_put_contents(ServiceProviderMock::GetFileConfPath(), json_encode($aData));

		$iErroCode = 666;
		self::assertEquals(LoginWebPage::LOGIN_FSM_ERROR, $this->InvokeNonPublicMethod(HybridAuthLoginExtension::class, 'OnCheckCredentials', new HybridAuthLoginExtension(), [&$iErroCode]));

		self::assertEquals(LoginWebPage::EXIT_CODE_NOTAUTHORIZED, $iErroCode);
	}

	private function GivenProvisioningService(): ProvisioningService
	{
		$oInstance = $this->createMock(ProvisioningService::class);
		ProvisioningService::SetInstance($oInstance);
		return $oInstance;
	}

	private function CreateUserExternal(string $sLogin): UserExternal
	{
		$oSet = new \ormLinkSet(\UserExternal::class, 'profile_list', \DBObjectSet::FromScratch(\URP_UserProfile::class));
		$oSet->AddItem(MetaModel::NewObject('URP_UserProfile', ['profileid' => self::$aURP_Profiles['Administrator'], 'reason' => 'UNIT Tests']));

		/** @var UserExternal $oUser */
		$oUser = $this->createObject(UserExternal::class, [
			'login' => $sLogin,
			'language' => 'EN US',
			'profile_list' => $oSet,
			'status' => 'disabled',
		]);

		return $oUser;
	}
}
