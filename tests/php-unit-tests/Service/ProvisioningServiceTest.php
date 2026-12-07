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
use Combodo\iTop\HybridAuth\HybridProvisioningAuthException;
use Combodo\iTop\HybridAuth\Service\ProvisioningService;
use DBObjectSearch;
use DBObjectSet;
use Hybridauth\User\Profile;
use LoginWebPage;
use Person;

require_once __DIR__."/AbstractTestHybridauth.php";

/**
 * @group use-classical-profiles
 */
class ProvisioningServiceTest extends AbstractTestHybridauth
{
	public const USE_TRANSACTION = false;

	//nominal usecase
	public function testDoProvisioningCreationOKUsingDefaultConfiguredOrgAndProfiles()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_contact', true);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_user', true);
		Config::$oConfig->SetDefaultLanguage('EN US');

		$sDefaultOrgName = $this->sUniqId;
		$oOrg = $this->CreateOrganization($sDefaultOrgName);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_organization', $sDefaultOrgName);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', null);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profile', null);

		$sEmail = $this->sUniqId."@test.fr";
		self::assertNull(LoginWebPage::FindPerson($sEmail));
		self::assertNull(LoginWebPage::FindUser($sEmail));

		$oProfileWithMostFields = new Profile();
		$oProfileWithMostFields->email = $this->sUniqId."@test.fr";
		$oProfileWithMostFields->firstName = 'firstNameA';
		$oProfileWithMostFields->lastName = 'lastNameA';
		$oProfileWithMostFields->phone = '456978';
		[$oReturnedCreatedPerson, $oReturnedCreatedUser] = ProvisioningService::GetInstance()->DoProvisioning($this->sLoginMode, $sEmail, $oProfileWithMostFields);

		/** @var ?\Person $oFoundPerson */
		$oFoundPerson = LoginWebPage::FindPerson($sEmail);
		self::assertNotNull($oFoundPerson);
		$this->assertEquals($oFoundPerson->GetKey(), $oReturnedCreatedPerson->GetKey(), "Person creation OK");

		self::assertEquals($oProfileWithMostFields->firstName, $oFoundPerson->Get('first_name'));
		self::assertEquals($oProfileWithMostFields->lastName, $oFoundPerson->Get('name'));
		self::assertEquals($sEmail, $oFoundPerson->Get('email'));
		self::assertEquals($oOrg->GetKey(), $oFoundPerson->Get('org_id'));
		self::assertEquals($oProfileWithMostFields->phone, $oFoundPerson->Get('phone'));

		/** @var ?\User $oFoundUser */
		$oFoundUser = LoginWebPage::FindUser($sEmail);
		self::assertNotNull($oFoundUser);
		$this->assertEquals($oFoundUser->GetKey(), $oReturnedCreatedUser->GetKey(), "User creation OK");

		self::assertEquals($sEmail, $oFoundUser->Get('login'));
		self::assertEquals($oFoundPerson->GetKey(), $oFoundUser->Get('contactid'));
		self::assertEquals('EN US', $oFoundUser->Get('language'));
		$this->assertUserProfiles($oFoundUser, ['Portal user']);
	}

	//nominal usecase
	public function testDoProvisioningCreationOKUsingLogin()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_contact', true);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_user', true);
		Config::$oConfig->SetDefaultLanguage('EN US');

		$sDefaultOrgName = $this->sUniqId;
		$oOrg = $this->CreateOrganization($sDefaultOrgName);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_organization', $sDefaultOrgName);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', null);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profile', null);

		$sEmail = $this->sUniqId."@test.fr";
		self::assertNull(LoginWebPage::FindPerson($sEmail));
		self::assertNull(LoginWebPage::FindUser($sEmail));

		$sLogin = "LOGIN-".$this->sUniqId;
		$oProfileWithMostFields = new Profile();
		$oProfileWithMostFields->email = $this->sUniqId."@test.fr";
		$oProfileWithMostFields->firstName = 'firstNameA';
		$oProfileWithMostFields->lastName = 'lastNameA';
		$oProfileWithMostFields->phone = '456978';
		[$oReturnedCreatedPerson, $oReturnedCreatedUser] = ProvisioningService::GetInstance()->DoProvisioning($this->sLoginMode, $sLogin, $oProfileWithMostFields);

		/** @var ?\Person $oFoundPerson */
		$oFoundPerson = LoginWebPage::FindPerson($sEmail);
		self::assertNotNull($oFoundPerson);
		$this->assertEquals($oFoundPerson->GetKey(), $oReturnedCreatedPerson->GetKey(), "Person creation OK");

		$oFoundUser = LoginWebPage::FindUser($sLogin);
		self::assertNotNull($oFoundUser);
		$this->assertEquals($oFoundUser->GetKey(), $oReturnedCreatedUser->GetKey(), "User creation OK");
	}

	public function testDoProvisioningRefreshWithLoginDifferentFromEmailReusesSamePersonAndKeepsUserLink()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_contact', true);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_user', true);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'refresh_existing_contact', true);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'refresh_existing_user', true);
		Config::$oConfig->SetDefaultLanguage('EN US');

		$sDefaultOrgName = $this->sUniqId;
		$this->CreateOrganization($sDefaultOrgName);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_organization', $sDefaultOrgName);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', ['Portal user']);

		$sEmail = $this->sUniqId.'@test.fr';
		$sLogin = 'LOGIN-'.$this->sUniqId;
		self::assertNull(LoginWebPage::FindPerson($sEmail));
		self::assertNull(LoginWebPage::FindUser($sLogin));

		$oFirstUserProfile = new Profile();
		$oFirstUserProfile->email = $sEmail;
		$oFirstUserProfile->firstName = 'firstNameA';
		$oFirstUserProfile->lastName = 'lastNameA';
		[$oFirstPerson, $oFirstUser] = ProvisioningService::GetInstance()->DoProvisioning($this->sLoginMode, $sLogin, $oFirstUserProfile);
		self::assertNotNull($oFirstPerson);
		self::assertEquals($oFirstPerson->GetKey(), $oFirstUser->Get('contactid'));

		$oSecondUserProfile = new Profile();
		$oSecondUserProfile->email = $sEmail;
		$oSecondUserProfile->firstName = 'firstNameB';
		$oSecondUserProfile->lastName = 'lastNameB';
		[$oSecondPerson, $oSecondUser] = ProvisioningService::GetInstance()->DoProvisioning($this->sLoginMode, $sLogin, $oSecondUserProfile);

		self::assertEquals($oFirstPerson->GetKey(), $oSecondPerson->GetKey(), 'Refresh should reuse the existing Person');
		self::assertEquals($oFirstUser->GetKey(), $oSecondUser->GetKey(), 'Refresh should reuse the existing UserExternal');

		self::assertEquals(1, $this->CountObjects('Person', 'email', $sEmail), 'No duplicate Person should be created');
		self::assertEquals(1, $this->CountObjects('UserExternal', 'login', $sLogin), 'No duplicate UserExternal should be created');
		self::assertEquals(0, $this->CountObjects('UserExternal', 'login', $sEmail), 'No UserExternal should be created with the email as login');

		/** @var \Person $oFoundPerson */
		$oFoundPerson = LoginWebPage::FindPerson($sEmail);
		self::assertEquals($oFirstPerson->GetKey(), $oFoundPerson->GetKey());
		self::assertEquals('firstNameB', $oFoundPerson->Get('first_name'));
		self::assertEquals('lastNameB', $oFoundPerson->Get('name'));

		/** @var \UserExternal $oFoundUser */
		$oFoundUser = LoginWebPage::FindUser($sLogin);
		self::assertEquals($oFirstUser->GetKey(), $oFoundUser->GetKey());
		self::assertEquals($sLogin, $oFoundUser->Get('login'));
		self::assertEquals($oFirstPerson->GetKey(), $oFoundUser->Get('contactid'), 'UserExternal should remain linked to the same Person');

		$oFirstUser->DBDelete();
		$oSecondUser->DBDelete();
		$oFirstPerson->DBDelete();
		$oSecondPerson->DBDelete();
	}

	private function CountObjects(string $sClass, string $sAttCode, string $sValue): int
	{
		$oSearch = DBObjectSearch::FromOQL("SELECT $sClass WHERE $sAttCode = :value", ['value' => $sValue]);
		$oSearch->AllowAllData();

		return (new DBObjectSet($oSearch))->Count();
	}

	//nominal usecase
	public function testDoProvisioningCreateUserWithoutPerson()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_contact', false);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_user', true);
		Config::$oConfig->SetDefaultLanguage('EN US');

		$sDefaultOrgName = $this->sUniqId;
		$oOrg = $this->CreateOrganization($sDefaultOrgName);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_organization', $sDefaultOrgName);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', null);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profile', null);

		$sEmail = $this->sUniqId.'@test.fr';
		self::assertNull(LoginWebPage::FindPerson($sEmail));
		self::assertNull(LoginWebPage::FindUser($sEmail));

		$sLogin = 'LOGIN-'.$this->sUniqId;
		$oProfileWithMostFields = new Profile();
		$oProfileWithMostFields->email = $this->sUniqId.'@test.fr';
		$oProfileWithMostFields->firstName = 'firstNameA';
		$oProfileWithMostFields->lastName = 'lastNameA';
		$oProfileWithMostFields->phone = '456978';
		[$oReturnedCreatedPerson, $oReturnedCreatedUser] = ProvisioningService::GetInstance()->DoProvisioning($this->sLoginMode, $sLogin, $oProfileWithMostFields);

		self::assertNull($oReturnedCreatedPerson, 'No Person should have been created if "synchronize_contact" is false');

		/** @var ?\Person $oFoundPerson */
		$oFoundPerson = LoginWebPage::FindPerson($sEmail);
		self::assertNull($oFoundPerson, 'No Person should exist if "synchronize_contact" is false');

		$oFoundUser = LoginWebPage::FindUser($sLogin);
		self::assertNotNull($oFoundUser);
		$this->assertEquals($oFoundUser->GetKey(), $oReturnedCreatedUser->GetKey(), 'User should have been created if "synchronize_user" is true');
	}

	public function testDoProvisioningCreateUserWithoutPersonButSynchronizeContactIsTrue()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_contact', true);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_user', true);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'refresh_existing_contact', true);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'refresh_existing_user', true);
		Config::$oConfig->SetDefaultLanguage('EN US');

		$sDefaultOrgName = $this->sUniqId;
		$oOrg = $this->CreateOrganization($sDefaultOrgName);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_organization', $sDefaultOrgName);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', null);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profile', null);

		$sLogin = 'LOGIN-'.$this->sUniqId;
		$oProfileWithMostFields = new Profile();
		$oProfileWithMostFields->email = '';
		$oProfileWithMostFields->firstName = '';
		$oProfileWithMostFields->lastName = '';
		$oProfileWithMostFields->phone = null;
		[$oReturnedCreatedPerson, $oReturnedCreatedUser] = ProvisioningService::GetInstance()->DoProvisioning($this->sLoginMode, $sLogin, $oProfileWithMostFields);

		self::assertNull($oReturnedCreatedPerson, 'No Person should have been created if no contact provided');

		$oFoundUser = LoginWebPage::FindUser($sLogin);
		self::assertNotNull($oFoundUser);
		$this->assertEquals($oFoundUser->GetKey(), $oReturnedCreatedUser->GetKey(), 'User should have been created if "synchronize_user" is true');
	}

	public function testDoProvisioningCreationOK_SynchronizingOrgProfilesAndAllowedORgsViaIdpMatching()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_contact', true);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_user', true);
		Config::$oConfig->SetDefaultLanguage('EN US');
		$this->InitializeGroupsToProfile($this->sLoginMode, ["profile_id1" => "Change Approver", "profile_id2" => ["Administrator", "Configuration Manager"]]);

		$sOrgName1 = "anotherorg_".$this->sUniqId;
		$oOrg1 = $this->CreateOrganization($sOrgName1);
		$sOrgName2 = $this->CreateOrgAndGetName();
		$sOrgName3 = $this->CreateOrgAndGetName();
		$this->InitializeGroupsToOrgs($this->sLoginMode, ["org_id1" => $sOrgName1, "org_id2" => [$sOrgName2, $sOrgName3]]);

		$sDefaultOrgName = $this->sUniqId;
		$oOrg = $this->CreateOrganization($sDefaultOrgName);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_organization', $sDefaultOrgName);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', null);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profile', null);

		$sEmail = $this->sUniqId."@test.fr";
		self::assertNull(LoginWebPage::FindPerson($sEmail));
		self::assertNull(LoginWebPage::FindUser($sEmail));

		$oProfileWithMostFields = new Profile();
		$oProfileWithMostFields->data['groups'] = ['profile_id1', 'profile_id2'];
		$oProfileWithMostFields->data['allowed_orgs'] = ['org_id2'];
		$oProfileWithMostFields->data['organization'] = 'org_id1';
		$oProfileWithMostFields->email = $this->sUniqId."@test.fr";
		$oProfileWithMostFields->firstName = 'firstNameA';
		$oProfileWithMostFields->lastName = 'lastNameA';
		$oProfileWithMostFields->phone = '456978';
		[$oReturnedCreatedPerson, $oReturnedCreatedUser] = ProvisioningService::GetInstance()->DoProvisioning($this->sLoginMode, $sEmail, $oProfileWithMostFields);

		/** @var ?\Person $oFoundPerson */
		$oFoundPerson = LoginWebPage::FindPerson($sEmail);
		self::assertNotNull($oFoundPerson);
		$this->assertEquals($oFoundPerson->GetKey(), $oReturnedCreatedPerson->GetKey(), "Person creation OK");

		self::assertEquals($oProfileWithMostFields->firstName, $oFoundPerson->Get('first_name'));
		self::assertEquals($oProfileWithMostFields->lastName, $oFoundPerson->Get('name'));
		self::assertEquals($sEmail, $oFoundPerson->Get('email'));
		self::assertEquals($oOrg1->GetKey(), $oFoundPerson->Get('org_id'), "org should come from org_id1/$sOrgName1/{$oOrg1->GetKey()} and not from default org $sDefaultOrgName/{$oOrg->GetKey()}");
		self::assertEquals($oProfileWithMostFields->phone, $oFoundPerson->Get('phone'));

		/** @var ?\User $oFoundUser */
		$oFoundUser = LoginWebPage::FindUser($sEmail);
		self::assertNotNull($oFoundUser);
		$this->assertEquals($oFoundUser->GetKey(), $oReturnedCreatedUser->GetKey(), "User creation OK");

		self::assertEquals($sEmail, $oFoundUser->Get('login'));
		self::assertEquals($oFoundPerson->GetKey(), $oFoundUser->Get('contactid'));
		self::assertEquals('EN US', $oFoundUser->Get('language'));
		$this->assertUserProfiles($oFoundUser, ['Change Approver', 'Administrator', 'Configuration Manager']);
		$this->assertAllowedOrg($oFoundUser, [$sOrgName1, $sOrgName2, $sOrgName3]);
	}

	public function testDoProvisioning_RefreshOKFromConfiguredDefaultOrgProfiles()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_contact', true);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_user', true);
		Config::$oConfig->SetDefaultLanguage('EN US');
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'refresh_existing_user', true);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'refresh_existing_contact', true);

		$sEmail = $this->sUniqId."@test.fr";
		$sDefaultOrgName = $this->sUniqId;
		$oOrg = $this->CreateOrganization($sDefaultOrgName);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_organization', $sDefaultOrgName);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', ['Portal user']);

		$oUserProfile = new Profile();
		$oUserProfile->email = $sEmail;
		[$oReturnedCreatedPerson, $oReturnedCreatedUser] = ProvisioningService::GetInstance()->DoProvisioning($this->sLoginMode, $sEmail, $oUserProfile);
		self::assertNotNull(LoginWebPage::FindPerson($sEmail));
		self::assertNotNull(LoginWebPage::FindUser($sEmail));

		$sDefaultOrgName2 = "anotherorg_".$this->sUniqId;
		$oOrg2 = $this->CreateOrganization($sDefaultOrgName2);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_organization', $sDefaultOrgName2);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', ['Configuration Manager']);

		$oProfileWithMostFields = new Profile();
		$oProfileWithMostFields->email = $sEmail;
		$oProfileWithMostFields->firstName = 'firstNameA';
		$oProfileWithMostFields->lastName = 'lastNameA';
		$oProfileWithMostFields->phone = '456978';
		[$oReturnedCreatedPerson, $oReturnedCreatedUser] = ProvisioningService::GetInstance()->DoProvisioning($this->sLoginMode, $sEmail, $oProfileWithMostFields);

		/** @var ?\Person $oFoundPerson */
		$oFoundPerson = LoginWebPage::FindPerson($sEmail);
		self::assertNotNull($oFoundPerson);
		$this->assertEquals($oFoundPerson->GetKey(), $oReturnedCreatedPerson->GetKey(), "Person refresh OK");

		self::assertEquals($oProfileWithMostFields->firstName, $oFoundPerson->Get('first_name'));
		self::assertEquals($oProfileWithMostFields->lastName, $oFoundPerson->Get('name'));
		self::assertEquals($sEmail, $oFoundPerson->Get('email'));
		self::assertEquals($oOrg2->GetKey(), $oFoundPerson->Get('org_id'));
		self::assertEquals($oProfileWithMostFields->phone, $oFoundPerson->Get('phone'));

		/** @var ?\User $oFoundUser */
		$oFoundUser = LoginWebPage::FindUser($sEmail);
		self::assertNotNull($oFoundUser);
		$this->assertEquals($oFoundUser->GetKey(), $oReturnedCreatedUser->GetKey(), "User refresh OK");

		self::assertEquals($sEmail, $oFoundUser->Get('login'));
		self::assertEquals($oFoundPerson->GetKey(), $oFoundUser->Get('contactid'));
		self::assertEquals('EN US', $oFoundUser->Get('language'));
		$this->assertUserProfiles($oFoundUser, ['Configuration Manager']);
	}

	public function testDoProvisioningRefreshOK_SynchronizingOrgProfilesAndAllowedORgsViaIdpMatching()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_contact', true);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_user', true);
		Config::$oConfig->SetDefaultLanguage('EN US');
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'refresh_existing_user', true);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'refresh_existing_contact', true);

		$sEmail = $this->sUniqId."@test.fr";
		$sDefaultOrgName = $this->sUniqId;
		$oOrg = $this->CreateOrganization($sDefaultOrgName);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_organization', $sDefaultOrgName);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', ['Portal user']);

		$oUserProfile = new Profile();
		$oUserProfile->email = $sEmail;
		[$oReturnedCreatedPerson, $oReturnedCreatedUser] = ProvisioningService::GetInstance()->DoProvisioning($this->sLoginMode, $sEmail, $oUserProfile);

		self::assertNotNull(LoginWebPage::FindPerson($sEmail));
		self::assertNotNull(LoginWebPage::FindUser($sEmail));

		$sDefaultOrgName2 = "anotherdefaultorg_".$this->sUniqId;
		$oOrg2 = $this->CreateOrganization($sDefaultOrgName2);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_organization', $sDefaultOrgName2);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', ['Configuration Manager']);
		$this->InitializeGroupsToProfile($this->sLoginMode, ["profile_id1" => "Change Approver", "profile_id2" => ["Administrator", "Configuration Manager"]]);

		$sOrgName1 = "anotherorg_".$this->sUniqId;
		$oOrg1 = $this->CreateOrganization($sOrgName1);
		$sOrgName2 = $this->CreateOrgAndGetName();
		$sOrgName3 = $this->CreateOrgAndGetName();
		$this->InitializeGroupsToOrgs($this->sLoginMode, ["org_id1" => $sOrgName1, "org_id2" => [$sOrgName2, $sOrgName3]]);

		$oProfileWithMostFields = new Profile();
		$oProfileWithMostFields->data['groups'] = ['profile_id1', 'profile_id2'];
		$oProfileWithMostFields->data['allowed_orgs'] = ['org_id1', 'org_id2'];
		$oProfileWithMostFields->data['organization'] = ['org_id1'];
		$oProfileWithMostFields->email = $sEmail;
		$oProfileWithMostFields->firstName = 'firstNameA';
		$oProfileWithMostFields->lastName = 'lastNameA';
		$oProfileWithMostFields->phone = '456978';
		[$oReturnedCreatedPerson, $oReturnedCreatedUser] = ProvisioningService::GetInstance()->DoProvisioning($this->sLoginMode, $sEmail, $oProfileWithMostFields);

		/** @var ?\Person $oFoundPerson */
		$oFoundPerson = LoginWebPage::FindPerson($sEmail);
		self::assertNotNull($oFoundPerson);
		$this->assertEquals($oFoundPerson->GetKey(), $oReturnedCreatedPerson->GetKey(), "Person refresh OK");

		self::assertEquals($oProfileWithMostFields->firstName, $oFoundPerson->Get('first_name'));
		self::assertEquals($oProfileWithMostFields->lastName, $oFoundPerson->Get('name'));
		self::assertEquals($sEmail, $oFoundPerson->Get('email'));
		self::assertEquals($oOrg1->GetKey(), $oFoundPerson->Get('org_id'), "org should come from org_id1/$sOrgName1/{$oOrg1->GetKey()} and not from default org $sDefaultOrgName/{$oOrg->GetKey()}");

		self::assertEquals($oProfileWithMostFields->phone, $oFoundPerson->Get('phone'));

		/** @var ?\User $oFoundUser */
		$oFoundUser = LoginWebPage::FindUser($sEmail);
		self::assertNotNull($oFoundUser);
		$this->assertEquals($oFoundUser->GetKey(), $oReturnedCreatedUser->GetKey(), "User refresh OK");

		self::assertEquals($sEmail, $oFoundUser->Get('login'));
		self::assertEquals($oFoundPerson->GetKey(), $oFoundUser->Get('contactid'));
		self::assertEquals('EN US', $oFoundUser->Get('language'));
		$this->assertUserProfiles($oFoundUser, ['Change Approver', 'Administrator', 'Configuration Manager']);
		$this->assertAllowedOrg($oFoundUser, [$sOrgName1, $sOrgName2, $sOrgName3]);
	}

	public function testDoProvisioningRefreshFailsSSoConnectionForbiddenAndUserEndsUpWithDefaultProfilesAfterwhile()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_contact', true);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_user', true);
		Config::$oConfig->SetDefaultLanguage('EN US');
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'refresh_existing_user', true);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'refresh_existing_contact', true);

		$sEmail = $this->sUniqId."@test.fr";
		$sDefaultOrgName = $this->sUniqId;
		$this->CreateOrganization($sDefaultOrgName);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_organization', $sDefaultOrgName);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', ['Portal user']);

		$oUserProfile = new Profile();
		$oUserProfile->email = $sEmail;

		ProvisioningService::GetInstance()->DoProvisioning($this->sLoginMode, $sEmail, $oUserProfile);
		self::assertNotNull(LoginWebPage::FindPerson($sEmail));
		self::assertNotNull(LoginWebPage::FindUser($sEmail));

		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', ['Change Approver', 'Configuration Manager']);
		$this->InitializeGroupsToProfile($this->sLoginMode, ["profile_id1" => ["Administrator"]]);

		$oProfileWithEmptyProfileGroups = new Profile();
		$oProfileWithEmptyProfileGroups->email = $sEmail;
		//no profile associated to user
		$oProfileWithEmptyProfileGroups->data['groups'] = [];

		try {
			ProvisioningService::GetInstance()->DoProvisioning($this->sLoginMode, $sEmail, $oProfileWithEmptyProfileGroups);
			$this->fail("SSO should have failed with HybridProvisioningAuthException");
		} catch (HybridProvisioningAuthException $e) {
			//var_dump($e->getTraceAsString());
			$this->assertEquals("No sp group/profile matching found and no valid URP_Profile to attach to user", $e->getMessage());

			/** @var ?\User $oFoundUser */
			$oFoundUser = LoginWebPage::FindUser($sEmail, false);
			self::assertNotNull($oFoundUser);

			self::assertEquals('disabled', $oFoundUser->Get('status'));
			$this->assertUserProfiles($oFoundUser, ['Change Approver', 'Configuration Manager'], "When no profile found SSO should raise an exception and user end up with default profiles afterwhile");
		}
	}

	public static function GetEmailProvider()
	{
		return [
			'nominal case' => ['expected' => "sha@dok.fr"],
			'fetch email via another field' => ['expected' => "zo@meu.fr", 'sEmailIdPKey' => 'emailfield'],
			'fetch email via another field with null value' => ['expected' => "", 'sEmailIdPKey' => 'emailfield2'],
			'fetch email via a missing field' => ['expected' => "", 'sEmailIdPKey' => 'missing_field'],
		];
	}

	/**
	 * @dataProvider GetEmailProvider
	 */
	public function testGetEmail($sExpected, $sEmailIdPKey = null)
	{
		$this->Configure($this->sLoginMode, 'email_idp_key', $sEmailIdPKey);

		$oProfile = new Profile();
		$oProfile->email = "sha@dok.fr";
		$oProfile->data = [
			'emailfield' => "zo@meu.fr",
			'emailfield2' => null,
		];
		self::assertEquals($sExpected, ProvisioningService::GetInstance()->GetEmail($this->sLoginMode, $oProfile));
	}

	public function testGetEmail_NoEmailFound()
	{
		$oProfile = new Profile();
		self::assertEquals('', ProvisioningService::GetInstance()->GetEmail($this->sLoginMode, $oProfile));
	}

	public static function GetLoginProvider()
	{
		return [
			'use login field' => ['expected' => "gabu"],
			'fetch login via another field with null value/ email fallback' => ['expected' => "sha@dok.fr", 'sLoginIdPKey' => 'login2'],
			'fetch login / email fallback with email field' => ['expected' => "zo@meu.fr", 'sLoginIdPKey' => 'login2', '$sEmailField' => 'emailfield'],
			'fetch login via a missing field / email fallback' => ['expected' => "sha@dok.fr", 'sLoginIdPKey' => 'missing_field'],
		];
	}

	/**
	 * @dataProvider GetLoginProvider
	 */
	public function testGetLogin($sExpected, $sLoginIdPKey = null, $sEmailIdPKey = null)
	{
		$this->Configure($this->sLoginMode, 'login_idp_key', $sLoginIdPKey);
		$this->Configure($this->sLoginMode, 'email_idp_key', $sEmailIdPKey);
		$oProfile = new Profile();
		$oProfile->email = "sha@dok.fr";
		$oProfile->data = [
			'login' => 'gabu',
			'login2' => null,
			'emailfield' => "zo@meu.fr",
		];
		self::assertEquals($sExpected, ProvisioningService::GetInstance()->GetLogin($this->sLoginMode, $oProfile));
	}

	public function testGetLoginLegacyCase_UseEmail()
	{
		$oProfile = new Profile();
		$oProfile->email = "sha@dok.fr";
		self::assertEquals("sha@dok.fr", ProvisioningService::GetInstance()->GetLogin($this->sLoginMode, $oProfile));
	}
}
