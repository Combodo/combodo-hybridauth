<?php

namespace Combodo\iTop\HybridAuth\Test;

/**
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 * @backupGlobals disabled
 *
 */

use Combodo\iTop\HybridAuth\Config;
use Combodo\iTop\HybridAuth\Service\ProvisioningService;
use Hybridauth\User\Profile;
use LoginWebPage;
use Person;

require_once __DIR__."/AbstractTestHybridauth.php";

/**
 * @group use-classical-profiles
 */
class UserProvisioningServiceTest extends AbstractTestHybridauth
{
	public function testDoUserProvisioningShouldCreateUserWithDefaultProfiles()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', ['Portal user']);
		Config::$oConfig->SetDefaultLanguage('EN US');

		$sEmail = $this->sUniqId."@test.fr";
		$oPerson = $this->CreatePersonByEmail($sEmail);

		self::assertNull(LoginWebPage::FindUser($sEmail));

		$oReturnedCreatedUser = ProvisioningService::GetInstance()->DoUserProvisioning($this->sLoginMode, $sEmail, $oPerson, new Profile());

		/** @var ?\User $oFoundUser */
		$oFoundUser = LoginWebPage::FindUser($sEmail);
		self::assertNotNull($oFoundUser);
		$this->assertEquals($oFoundUser->GetKey(), $oReturnedCreatedUser->GetKey(), "User creation OK");

		self::assertEquals($sEmail, $oFoundUser->Get('login'));
		self::assertEquals($oPerson->GetKey(), $oFoundUser->Get('contactid'));
		self::assertEquals('EN US', $oFoundUser->Get('language'));
		$this->assertUserProfiles($oFoundUser, ['Portal user']);
	}

	public function testDoUserProvisioningShouldUpdateUserWithDefaultProfiles()
	{
		$sEmail = $this->sUniqId."@test.fr";
		$oPerson = $this->CreatePersonByEmail($sEmail);
		$oFoundUser = $this->CreateExternalUserWithProfilesAndAllowedOrgs($sEmail, ['Portal user']);
		self::assertEquals('FR FR', $oFoundUser->Get('language'));

		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'refresh_existing_user', true);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', ['Configuration Manager']);
		Config::$oConfig->SetDefaultLanguage('EN US');

		self::assertNotNull(LoginWebPage::FindUser($sEmail));
		ProvisioningService::GetInstance()->DoUserProvisioning($this->sLoginMode, $sEmail, $oPerson, new Profile());

		/** @var ?\User $oFoundUser */
		$oFoundUser = LoginWebPage::FindUser($sEmail);
		self::assertNotNull($oFoundUser);
		self::assertEquals($sEmail, $oFoundUser->Get('login'));
		self::assertEquals($oPerson->GetKey(), $oFoundUser->Get('contactid'));
		self::assertEquals('FR FR', $oFoundUser->Get('language'));
		$this->assertUserProfiles($oFoundUser, ['Configuration Manager']);
	}

	//No Person passed could impact both contactid and allowed orgs
	public function testDoUserProvisioningShouldUpdateUserWithDefaultProfiles_KeepPreviousContactIDWhenNoPersonProvisioning()
	{
		$sEmail = $this->sUniqId."@test.fr";
		$oPerson = $this->CreatePersonByEmail($sEmail);
		$sOrgName = $oPerson->Get('org_id->name');
		$oFoundUser = $this->CreateExternalUserWithProfilesAndAllowedOrgs($sEmail, ['Portal user']);
		$oFoundUser->Set('contactid', $oPerson->GetKey());
		$oFoundUser->DBWrite();

		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'refresh_existing_user', true);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', ['Configuration Manager']);

		$sOrgName1 = $this->CreateOrgAndGetName();
		$sOrgName2 = $this->CreateOrgAndGetName();

		$oUserProfile = new Profile();
		$oUserProfile->data['allowed_orgs'] = [$sOrgName1, $sOrgName2];

		/** @var ?\UserExternal $oUser */
		$oUser = LoginWebPage::FindUser($sEmail);
		self::assertNotNull($oUser);
		$this->assertAllowedOrg($oFoundUser, []);
		ProvisioningService::GetInstance()->DoUserProvisioning($this->sLoginMode, $sEmail, null, $oUserProfile);

		/** @var ?\UserExternal $oFoundUser */
		$oFoundUser = LoginWebPage::FindUser($sEmail);
		self::assertNotNull($oFoundUser);
		self::assertEquals($sEmail, $oFoundUser->Get('login'));
		$this->assertUserProfiles($oFoundUser, ['Configuration Manager']);
		self::assertEquals($oPerson->GetKey(), $oFoundUser->Get('contactid'));
		$this->assertAllowedOrg($oFoundUser, [$sOrgName, $sOrgName1, $sOrgName2]);
	}

	public function testDoUserProvisioningShouldUpdateUserWithIdPProfilesAndSetUserAsEnabled()
	{
		$sEmail = $this->sUniqId."@test.fr";
		$oPerson = $this->CreatePersonByEmail($sEmail);
		$oFoundUser = $this->CreateExternalUserWithProfilesAndAllowedOrgs($sEmail, ['Portal user']);
		$oFoundUser->Set('status', 'disabled');
		$oFoundUser->DBWrite();
		self::assertEquals('FR FR', $oFoundUser->Get('language'));

		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'refresh_existing_user', true);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', ['Configuration Manager']);
		Config::$oConfig->SetDefaultLanguage('EN US');

		self::assertNull(LoginWebPage::FindUser($sEmail), "Disabled user");
		$oUserProfile = new Profile();
		$oUserProfile->data['groups'] = ["Change Approver"];
		ProvisioningService::GetInstance()->DoUserProvisioning($this->sLoginMode, $sEmail, $oPerson, $oUserProfile);

		/** @var ?\User $oFoundUser */
		$oFoundUser = LoginWebPage::FindUser($sEmail);
		self::assertNotNull($oFoundUser);
		self::assertEquals($sEmail, $oFoundUser->Get('login'));
		self::assertEquals($oPerson->GetKey(), $oFoundUser->Get('contactid'));
		self::assertEquals('FR FR', $oFoundUser->Get('language'));
		self::assertEquals('enabled', $oFoundUser->Get('status'));
		$this->assertUserProfiles($oFoundUser, ['Change Approver']);
	}

	public function testDoUserProvisioningShouldNotRefreshIfFeatureIsDisabled()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', ['Configuration Manager']);

		$sEmail = $this->sUniqId."@test.fr";
		$oPerson = $this->CreatePersonByEmail($sEmail);
		$this->CreateExternalUserWithProfilesAndAllowedOrgs($sEmail, ['Portal user']);

		$oReturnedUser = ProvisioningService::GetInstance()->DoUserProvisioning($this->sLoginMode, $sEmail, $oPerson, new Profile());
		$this->assertUserProfiles($oReturnedUser, ['Portal user']);
		self::assertEquals(0, $oReturnedUser->Get('contactid'));
	}
}
