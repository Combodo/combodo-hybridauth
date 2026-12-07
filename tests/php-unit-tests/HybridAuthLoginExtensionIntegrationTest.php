<?php

namespace Combodo\iTop\HybridAuth\Test;

use Combodo\iTop\HybridAuth\HybridAuthLoginExtension;
use Combodo\iTop\HybridAuth\Test\Provider\ServiceProviderMock;
use Combodo\iTop\Test\UnitTest\ItopDataTestCase;
use Dict;
use Exception;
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
class HybridAuthLoginExtensionIntegrationTest extends ItopDataTestCase
{
	//iTop called from outside
	//users need to be persisted in DB
	public const USE_TRANSACTION = false;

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

		$_SESSION = [];
		$this->sUniqId = "OpenID".uniqid();
		$this->oOrg = $this->CreateOrganization($this->sUniqId);

		$oProfile = MetaModel::GetObjectFromOQL(
			"SELECT URP_Profiles WHERE name = :name",
			['name' => 'Configuration Manager'],
			true
		);
		$this->sEmail = $this->sUniqId."@test.fr";

		/** @var Person $oPerson */
		$oPerson = $this->createObject('Person', [
			'name' => $this->sEmail,
			'first_name' => $this->sEmail,
			'email' => $this->sEmail,
			'org_id' => $this->oOrg->GetKey(),
		]);

		$oSet = new \ormLinkSet(\UserExternal::class, 'profile_list', \DBObjectSet::FromScratch(\URP_UserProfile::class));
		$oSet->AddItem(MetaModel::NewObject('URP_UserProfile', ['profileid' => $oProfile->GetKey(), 'reason' => 'UNIT Tests']));

		$this->oUser = $this->createObject(UserExternal::class, [
			'login' => $this->sEmail,
			'contactid' => $oPerson->GetKey(),
			'language' => 'EN US',
			'profile_list' => $oSet,
		]);

		$sSsoMode = 'ServiceProviderMock';

		$aCurrentModuleSettings = $this->oiTopConfig->GetModuleSetting('combodo-hybridauth', 'providers', []);
		$aServiceProviderConf = array_merge(
			$aCurrentModuleSettings,
			[
				"$sSsoMode" => [
					'adapter' => 'Combodo\iTop\HybridAuth\Test\Provider\ServiceProviderMock',
					'keys' => [
						'id' => 'ID',
						'secret' => 'SECRET',
					],
					'enabled' => true,
				],
			]
		);

		$sPath = __DIR__.'/Provider/ServiceProviderMock.php';
		$this->oiTopConfig->SetModuleSetting('combodo-hybridauth', 'oauth_test_class_path', $sPath);
		$this->oiTopConfig->SetModuleSetting('combodo-hybridauth', 'providers', $aServiceProviderConf);
		$this->sLoginMode = "hybridauth-".$sSsoMode;
		$this->InitLoginMode($this->sLoginMode);

		//no provisioning
		$this->oiTopConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_user', false);
		$this->oiTopConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_contact', false);
		$this->oiTopConfig->SetModuleSetting('combodo-hybridauth', 'refresh_existing_user', false);
		$this->oiTopConfig->SetModuleSetting('combodo-hybridauth', 'refresh_existing_contact', false);
		$this->SaveItopConfFile();
	}

	protected function tearDown(): void
	{
		if (!is_null($this->sProvisionedUserPersonEmail)) {
			try {
				$oExpectedUser = MetaModel::GetObjectByColumn("UserExternal", "login", $this->sProvisionedUserPersonEmail);
				$oExpectedUser->DBDelete();
				$oExpectedPerson = MetaModel::GetObjectByColumn("Person", "email", $this->sProvisionedUserPersonEmail);
				$oExpectedPerson->DBDelete();
			} catch (Exception $e) {
				var_dump($e->getMessage());
			}
		}

		parent::tearDown();

		if (is_file(ServiceProviderMock::GetFileConfPath())) {
			@unlink(ServiceProviderMock::GetFileConfPath());
		}

		$_SESSION = [];
	}

	protected function InitLoginMode($sLoginMode)
	{
		$aAllowedLoginTypes = $this->oiTopConfig->GetAllowedLoginTypes();
		if (!in_array($sLoginMode, $aAllowedLoginTypes)) {
			$aAllowedLoginTypes[] = $sLoginMode;
			$this->oiTopConfig->SetAllowedLoginTypes($aAllowedLoginTypes);
		}
	}

	public function test_SSOConnectedAlready_NoiTopUserProvisioning_OK()
	{
		$aData = ['email' => $this->sEmail];
		file_put_contents(ServiceProviderMock::GetFileConfPath(), json_encode($aData));

		$sOutput = $this->CallItopUri("pages/UI.php", ['login_mode' => $this->sLoginMode]);
		$this->assertFalse(strpos($sOutput, "login-body"), "user logged in => no login page:".$sOutput);
		$this->assertTrue(false !== strpos($sOutput, $this->sEmail), "user logged (and email) in => his login . ".$this->sEmail." . should appear in the welcome page :".$sOutput);
	}

	public function test_SSOConnectedAlready_NoiTopUserProvisioning_UnknownUser()
	{
		$aData = ['email' => 'unknown_'.$this->sUniqId.'@titi.fr'];
		file_put_contents(ServiceProviderMock::GetFileConfPath(), json_encode($aData));

		$sOutput = $this->CallItopUri("pages/UI.php");
		$this->assertTrue(false !== strpos($sOutput, "login-body"), "user logged in => login page:".$sOutput);
		$this->assertFalse(strpos($sOutput, $this->sEmail), "user not logged in => name should not appear . ".$this->sEmail." . should appear in the welcome page :".$sOutput);
	}

	public function ProfileProvider()
	{
		return [
			'portal user' => ['sProfile' => "Portal user", 'bPortalPage' => true],
			'config manager' => ['sProfile' => "Configuration Manager"],
		];
	}

	/**
	 * @dataProvider ProfileProvider
	 */
	public function test_SSOConnectedAlready_WithiTopUserProvisioning_OK($sProfile, $bPortalPage = false)
	{
		$this->oiTopConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_user', true);
		$this->oiTopConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_contact', true);
		$this->oiTopConfig->SetModuleSetting('combodo-hybridauth', 'default_organization', $this->oOrg->Get('name'));
		$this->oiTopConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', [$sProfile]);

		$this->SaveItopConfFile();

		$this->sProvisionedUserPersonEmail = 'usercontacttoprovision_'.$this->sUniqId.'@test.fr';
		$sFirstName = $this->sUniqId."_firstName";
		$sLatName = $this->sUniqId."_lastName";
		$sPhone = "123456789";
		$aData = [
			'email' => $this->sProvisionedUserPersonEmail,
			'firstName' => $sFirstName,
			'lastName' => $sLatName,
			'phone' => $sPhone,
		];
		file_put_contents(ServiceProviderMock::GetFileConfPath(), json_encode($aData));
		$sOutput = $this->CallItopUri("pages/UI.php", ['login_mode' => $this->sLoginMode]);

		if (!$bPortalPage) {
			$this->assertFalse(strpos($sOutput, "login-body"), "user logged in => no login page:".$sOutput);
			$this->assertTrue(
				false !== strpos($sOutput, $sFirstName),
				"user logged in => his firstname . ".$sFirstName." . should appear in the welcome page :".$sOutput
			);
			$this->assertTrue(
				false !== strpos($sOutput, $sLatName),
				"user logged in => his lastname . ".$sLatName." . should appear in the welcome page :".$sOutput
			);
		}

		$this->VerifyProvisioningIsOk($sFirstName, $sPhone, $sLatName, $sProfile, $this->oOrg->GetKey());
	}

	public function test_SSOConnectedAlready_WithiTopUserProvisioningByLogin_OK()
	{
		$sProfile = 'Configuration Manager';
		$this->oiTopConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_user', true);
		$this->oiTopConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_contact', true);
		$this->oiTopConfig->SetModuleSetting('combodo-hybridauth', 'default_organization', $this->oOrg->Get('name'));
		$this->oiTopConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', [$sProfile]);

		$this->SaveItopConfFile();

		$this->sProvisionedUserPersonEmail = 'usercontacttoprovision_'.$this->sUniqId.'@test.fr';
		$sLogin = 'LOGIN_'.$this->sUniqId;
		$sFirstName = $this->sUniqId."_firstName";
		$sLatName = $this->sUniqId."_lastName";
		$sPhone = "123456789";
		$aData = [
			'email' => $this->sProvisionedUserPersonEmail,
			'login' => $sLogin,
			'firstName' => $sFirstName,
			'lastName' => $sLatName,
			'phone' => $sPhone,
		];
		file_put_contents(ServiceProviderMock::GetFileConfPath(), json_encode($aData));
		$sOutput = $this->CallItopUri("pages/UI.php", ['login_mode' => $this->sLoginMode]);

		$this->assertFalse(strpos($sOutput, "login-body"), "user logged in => no login page:".$sOutput);
		$this->assertTrue(
			false !== strpos($sOutput, $sFirstName),
			"user logged in => his firstname . ".$sFirstName." . should appear in the welcome page :".$sOutput
		);
		$this->assertTrue(
			false !== strpos($sOutput, $sLatName),
			"user logged in => his lastname . ".$sLatName." . should appear in the welcome page :".$sOutput
		);

		$this->VerifyProvisioningIsOk($sFirstName, $sPhone, $sLatName, $sProfile, $this->oOrg->GetKey(), $sLogin);
	}

	public function test_SSOConnectedAlready_WithiTopUserProvisioning_UseIdPOrg_OK()
	{
		$sProfile = "Configuration Manager";
		$this->oiTopConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_user', true);
		$this->oiTopConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_contact', true);
		$this->oiTopConfig->SetModuleSetting('combodo-hybridauth', 'default_organization', $this->oOrg->Get('name'));
		$this->oiTopConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', [$sProfile]);

		$this->SaveItopConfFile();

		$this->sProvisionedUserPersonEmail = 'usercontacttoprovision_'.$this->sUniqId.'@test.fr';
		$sFirstName = $this->sUniqId."_firstName";
		$sLatName = $this->sUniqId."_lastName";
		$sPhone = "123456789";

		$sIdPOrgName = "IdP_".$this->sUniqId;
		$oIdPOrg = $this->CreateOrganization($sIdPOrgName);
		$aData = [
			'email' => $this->sProvisionedUserPersonEmail,
			'firstName' => $sFirstName,
			'lastName' => $sLatName,
			'phone' => $sPhone,
			'organization' => $sIdPOrgName,
		];
		file_put_contents(ServiceProviderMock::GetFileConfPath(), json_encode($aData));
		$sOutput = $this->CallItopUri("pages/UI.php", ['login_mode' => $this->sLoginMode]);

		$this->assertFalse(strpos($sOutput, "login-body"), "user logged in => no login page:".$sOutput);
		$this->VerifyProvisioningIsOk($sFirstName, $sPhone, $sLatName, $sProfile, $oIdPOrg->GetKey());
	}

	private function VerifyProvisioningIsOk(string $sFirstName, string $sPhone, string $sLatName, string $sProfile, string $sOrgId, $sLogin = null): void
	{
		/** @var ?\Person $oExpectedPerson */
		$oExpectedPerson = MetaModel::GetObjectByColumn("Person", "email", $this->sProvisionedUserPersonEmail);
		$this->assertNotNull($oExpectedPerson);
		$this->assertEquals($sFirstName, $oExpectedPerson->Get('first_name'));
		$this->assertEquals($sPhone, $oExpectedPerson->Get('phone'));
		$this->assertEquals($sLatName, $oExpectedPerson->Get('name'));
		$this->assertEquals($sOrgId, $oExpectedPerson->Get('org_id'));

		/** @var ?\User $oExpectedUser */
		$oExpectedUser = MetaModel::GetObjectByColumn("UserExternal", "login", $sLogin ?? $this->sProvisionedUserPersonEmail);
		$this->assertNotNull($oExpectedUser);
		$this->assertEquals($oExpectedPerson->GetKey(), $oExpectedUser->Get('contactid'));
		$oProfilesSet = $oExpectedUser->Get('profile_list');
		$this->assertEquals(1, $oProfilesSet->Count());
		while ($oProfile = $oProfilesSet->Fetch()) {
			$this->assertEquals($sProfile, $oProfile->Get('profile'));
		}
	}

	public function testLandingPage()
	{
		$aData = ['email' => $this->sEmail];
		file_put_contents(ServiceProviderMock::GetFileConfPath(), json_encode($aData));
		$sOutput = $this->CallItopUri("env-".$this->GetTestEnvironment()."/combodo-hybridauth/landing.php?login_mode=".$this->sLoginMode);
		$this->assertFalse(strpos($sOutput, "login-body"), "user logged in => no login page:".$sOutput);
		$this->assertFalse(strpos($sOutput, "An error occurred"), "An error occurred should NOT appear in output: ".$this->sEmail." . should appear in the welcome page :".$sOutput);
	}

	public function testLandingPageFailureNoLoginModeProvided()
	{
		$aData = ['email' => $this->sEmail];
		file_put_contents(ServiceProviderMock::GetFileConfPath(), json_encode($aData));
		$sOutput = $this->CallItopUri("env-".$this->GetTestEnvironment()."/combodo-hybridauth/landing.php");
		$this->assertTrue(false !== strpos($sOutput, "login-body"), "user logged in => login page:".$sOutput);
		$this->assertTrue(false !== strpos($sOutput, Dict::S('HybridAuth:Error:UserNotAllowed')), "An error occurred should appear in output: ".$this->sEmail." . should appear in the welcome page :".$sOutput);
	}

	public function testLandingPageFailureInvalidSSOLoginMode()
	{
		$aData = ['email' => $this->sEmail];
		file_put_contents(ServiceProviderMock::GetFileConfPath(), json_encode($aData));
		$sOutput = $this->CallItopUri("env-".$this->GetTestEnvironment()."/combodo-hybridauth/landing.php?login_mode=hybridauth-badlyconfigured");
		$this->assertTrue(false !== strpos($sOutput, "login-body"), "user logged in => login page:".$sOutput);
	}

	public function testListSupportedLoginModes()
	{
		MetaModel::GetConfig()->SetAllowedLoginTypes(
			[
				'form',
				'hybridauth-allowed-enabled-provider',
				'hybridauth-allowed-disabled-provider',
				'hybridauth-allowed-enabled-provider2',
				'hybridauth-allowed-disabled-provider2',
				'hybridauth-allowed-notconfigured-provider',
			]
		);

		MetaModel::GetConfig()->SetModuleSetting(
			'combodo-hybridauth',
			'providers',
			[
				'notallowed-enabled-provider' => [ 'enabled' => true ],
				'allowed-enabled-provider' => [ 'enabled' => true ],
				'allowed-disabled-provider' => [ 'enabled' => false ],
				'allowed-enabled-provider2' => [ 'enabled' => true ],
				'allowed-disabled-provider2' => [ 'enabled' => false ],
			]
		);

		$oHybridAuthLoginExtension = new HybridAuthLoginExtension();
		$this->assertEquals(
			['hybridauth-allowed-enabled-provider', 'hybridauth-allowed-enabled-provider2'],
			$oHybridAuthLoginExtension->ListSupportedLoginModes()
		);
	}

	public function testGetTwigContext_BasicConf()
	{
		$sMode = 'basic-buttons';

		MetaModel::GetConfig()->SetAllowedLoginTypes([ "hybridauth-$sMode" ]);

		MetaModel::GetConfig()->SetModuleSetting(
			'combodo-hybridauth',
			'providers',
			[ "$sMode" => [ 'enabled' => true ]]
		);

		$oHybridAuthLoginExtension = new HybridAuthLoginExtension();
		$aExpected = [
			[
				'sLoginMode' => "hybridauth-$sMode",
				'sLabel' => Dict::Format('HybridAuth:Login:SignIn', $sMode),
				'sTooltip' => Dict::Format('HybridAuth:Login:SignInTooltip', $sMode),
				'sFaImage' => "fa-$sMode",
				'sIconUrl' => null,
			],
		];
		$this->assertEquals($aExpected, $oHybridAuthLoginExtension->GetTwigContext()->GetBlockExtension('login_sso_buttons')->GetData());
	}

	public function testGetTwigContext_EmptyLabel()
	{
		$sMode = 'basic-buttons';

		MetaModel::GetConfig()->SetAllowedLoginTypes([ "hybridauth-$sMode" ]);

		MetaModel::GetConfig()->SetModuleSetting(
			'combodo-hybridauth',
			'providers',
			[ "$sMode" => [ 'enabled' => true, 'label' => '', 'tooltip' => ' ' ]]
		);

		$oHybridAuthLoginExtension = new HybridAuthLoginExtension();
		$aExpected = [
			[
				'sLoginMode' => "hybridauth-$sMode",
				'sLabel' => Dict::Format('HybridAuth:Login:SignIn', $sMode),
				'sTooltip' => Dict::Format('HybridAuth:Login:SignInTooltip', $sMode),
				'sFaImage' => "fa-$sMode",
				'sIconUrl' => null,
			],
		];
		$this->assertEquals($aExpected, $oHybridAuthLoginExtension->GetTwigContext()->GetBlockExtension('login_sso_buttons')->GetData());
	}

	public function testGetTwigContext_MSGraph()
	{
		$sMode = 'MicrosoftGraph';

		MetaModel::GetConfig()->SetAllowedLoginTypes([ "hybridauth-$sMode" ]);

		MetaModel::GetConfig()->SetModuleSetting(
			'combodo-hybridauth',
			'providers',
			[ "$sMode" => [ 'enabled' => true ]]
		);

		$oHybridAuthLoginExtension = new HybridAuthLoginExtension();
		$aExpected = [
			[
				'sLoginMode' => "hybridauth-$sMode",
				'sLabel' => Dict::Format('HybridAuth:Login:SignIn', $sMode),
				'sTooltip' => Dict::Format('HybridAuth:Login:SignInTooltip', $sMode),
				'sFaImage' => "fa-microsoft",
				'sIconUrl' => null,
			],
		];
		$this->assertEquals($aExpected, $oHybridAuthLoginExtension->GetTwigContext()->GetBlockExtension('login_sso_buttons')->GetData());
	}

	public function testGetTwigContext_Icon()
	{
		$sMode = 'basic-buttons';

		MetaModel::GetConfig()->SetAllowedLoginTypes([ "hybridauth-$sMode" ]);

		MetaModel::GetConfig()->SetModuleSetting(
			'combodo-hybridauth',
			'providers',
			[ "$sMode" => [ 'enabled' => true, 'icon_url' => 'toto.png' ]]
		);

		$oHybridAuthLoginExtension = new HybridAuthLoginExtension();
		$aExpected = [
			[
				'sLoginMode' => "hybridauth-$sMode",
				'sLabel' => Dict::Format('HybridAuth:Login:SignIn', $sMode),
				'sTooltip' => Dict::Format('HybridAuth:Login:SignInTooltip', $sMode),
				'sFaImage' => null,
				'sIconUrl' => utils::GetAbsoluteUrlAppRoot().'toto.png',
			],
		];
		$this->assertEquals($aExpected, $oHybridAuthLoginExtension->GetTwigContext()->GetBlockExtension('login_sso_buttons')->GetData());
	}

	public function testGetTwigContext_ImageUrl()
	{
		$sMode = 'basic-buttons';

		MetaModel::GetConfig()->SetAllowedLoginTypes([ "hybridauth-$sMode" ]);

		MetaModel::GetConfig()->SetModuleSetting(
			'combodo-hybridauth',
			'providers',
			[ "$sMode" => [ 'enabled' => true, 'icon_url' => 'http://titi/toto.png' ]]
		);

		$oHybridAuthLoginExtension = new HybridAuthLoginExtension();
		$aExpected = [
			[
				'sLoginMode' => "hybridauth-$sMode",
				'sLabel' => Dict::Format('HybridAuth:Login:SignIn', $sMode),
				'sTooltip' => Dict::Format('HybridAuth:Login:SignInTooltip', $sMode),
				'sFaImage' => 'http://titi/toto.png',
				'sIconUrl' => 'http://titi/toto.png',
			],
		];
		$this->assertEquals($aExpected, $oHybridAuthLoginExtension->GetTwigContext()->GetBlockExtension('login_sso_buttons')->GetData());
	}

	public function testGetTwigContext_Labels()
	{
		$sMode = 'basic-buttons';

		MetaModel::GetConfig()->SetAllowedLoginTypes([ "hybridauth-$sMode" ]);

		MetaModel::GetConfig()->SetModuleSetting(
			'combodo-hybridauth',
			'providers',
			[ "$sMode" => [ 'enabled' => true, 'label' => "My Label", 'tooltip' => "My Tooltip" ]]
		);

		$oHybridAuthLoginExtension = new HybridAuthLoginExtension();
		$aExpected = [
			[
				'sLoginMode' => "hybridauth-$sMode",
				'sLabel' => 'My Label',
				'sTooltip' => 'My Tooltip',
				'sFaImage' => "fa-$sMode",
				'sIconUrl' => null,
			],
		];
		$this->assertEquals($aExpected, $oHybridAuthLoginExtension->GetTwigContext()->GetBlockExtension('login_sso_buttons')->GetData());
	}
}
