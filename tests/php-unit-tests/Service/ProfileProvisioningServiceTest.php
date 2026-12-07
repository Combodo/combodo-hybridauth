<?php

namespace Combodo\iTop\HybridAuth\Test;

/**
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 * @backupGlobals disabled
 * @group use-classical-profiles
 *
 */

use Combodo\iTop\HybridAuth\Config;
use Combodo\iTop\HybridAuth\HybridProvisioningAuthException;
use Combodo\iTop\HybridAuth\Service\ProvisioningService;
use Hybridauth\User\Profile;
use MetaModel;
use Person;
use UserExternal;
use UserRights;

require_once __DIR__."/AbstractTestHybridauth.php";

class ProfileProvisioningServiceTest extends AbstractTestHybridauth
{
	public function testSynchronizeProfilesForNewUserWhenNotLoggedIn(): void
	{
		// Ensure the configuration filter on joins
		Config::$oConfig->Set('security.disable_joined_classes_filter', false);
		// Ensure we are logged off to test SynchronizeProfiles profile writing
		UserRights::Logoff();
		$this->assertFalse(UserRights::IsLoggedIn());

		// Default SynchronizeProfile set up
		$this->InitializeGroupsToProfile($this->sLoginMode, ['provider_group' => 'Configuration Manager']);
		$oUserProfile = new Profile();
		$oUserProfile->data['groups'] = ['provider_group'];

		$sEmail = $this->sUniqId."@test.fr";
		$oUser = MetaModel::NewObject(UserExternal::class);
		$oUser->Set('login', $sEmail);

		$aProviderConf = Config::GetProviderConf($this->sLoginMode);
		ProvisioningService::GetInstance()->SynchronizeProfiles($this->sLoginMode, $sEmail, $oUser, $oUserProfile, $aProviderConf, "");

		$this->assertTrue($oUser->IsNew());

		// Write the user to the database to persist the changes (and the new profiles links)
		$oUser->DBWrite();

		// Ensure the user profiles are persisted and are the expected ones
		$oPersistedUser = MetaModel::GetObject(UserExternal::class, $oUser->GetKey(), true, true);

		$this->assertFalse(UserRights::IsLoggedIn());
		$this->assertSame(['Configuration Manager'], array_values(UserRights::ListProfiles($oPersistedUser)));
		$this->assertTrue(UserRights::HasProfile('Configuration Manager', $oPersistedUser));
	}

	public function testSynchronizeProfilesShouldUseDefaultProfilesIfIdpResponseDoesNotIncludeProfile()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', ['Portal user']);
		$this->InitializeGroupsToProfile($this->sLoginMode, ['A' => 'B']);

		//field 'groups' not found in IdP response
		//use fallback
		$this->CallProfileSynchronizationAndValidateProfilesAttachedAfterwhile(new Profile());
	}

	public function testSynchronizeProfilesShouldUseDefaultProfilesIfIdpResponseDoesNotMatchAnyExistingProfile()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', ['Portal user']);

		$oUserProfile = new Profile();
		$oUserProfile->data['groups'] = ['A' => 'B'];

		$this->expectExceptionMessage("no valid URP_Profile to attach to user");
		$this->expectException(HybridProvisioningAuthException::class);
		try {
			$this->CallProfileSynchronizationAndValidateProfilesAttachedAfterwhile($oUserProfile);
		} catch (HybridProvisioningAuthException $e) {
			$oUser = \LoginWebPage::FindUser($this->sUniqId."@test.fr", false);
			self::assertNotNull($oUser);
			self::assertEquals('disabled', $oUser->Get('status'));
			throw $e;
		}
	}

	public function testSynchronizeProfilesShouldUseDefaultProfilesIfProfileMatchingBadlyConfigured()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', ['Portal user']);
		$this->InitializeGroupsToProfile($this->sLoginMode, "groups_to_profiles set as string instead of array");

		$oUserProfile = new Profile();
		$oUserProfile->data['groups'] = ['sp_id1'];
		$this->CallProfileSynchronizationAndValidateProfilesAttachedAfterwhile($oUserProfile);
	}

	public function testSynchronizeProfilesAndSSOShouldFailIfIdpProfileResponseIsEmpty()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', ['Portal user']);
		$this->InitializeGroupsToProfile($this->sLoginMode, ["sp_id2" => "itop_profile2"]);

		$oUserProfile = new Profile();
		$oUserProfile->data['groups'] = [];

		$this->expectExceptionMessage("No sp group/profile matching found and no valid URP_Profile to attach to user");
		$this->expectException(HybridProvisioningAuthException::class);
		$oUser = $this->CallProfileSynchronizationAndValidateProfilesAttachedAfterwhile($oUserProfile);

		self::assertEquals('disabled', $oUser->Get('status'));
	}

	public function testSynchronizeProfilesAndSSOShouldFailIfIdpProfileResponseDoesNotMatchAnyConfiguredItopProfiles()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', ['Portal user']);
		$this->InitializeGroupsToProfile($this->sLoginMode, ["sp_id2" => "itop_profile2"]);

		$oUserProfile = new Profile();
		$oUserProfile->data['groups'] = ['sp_id1'];

		$this->expectExceptionMessage("No sp group/profile matching found and no valid URP_Profile to attach to user");
		$this->expectException(HybridProvisioningAuthException::class);
		$oUser = $this->CallProfileSynchronizationAndValidateProfilesAttachedAfterwhile($oUserProfile);

		self::assertEquals('disabled', $oUser->Get('status'));
	}

	public function testSynchronizeProfilesAndSSOShouldFailIfIdpProfileResponseMatchUnexistingProfilesOnly()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', ['Configuration Manager']);
		$this->InitializeGroupsToProfile($this->sLoginMode, ["sp_id1" => "unexisting_itop_profile1"]);

		$oUserProfile = new Profile();
		$oUserProfile->data['groups'] = ['sp_id1', 'sp_id2'];

		$this->expectExceptionMessage("no valid URP_Profile to attach to user");
		$this->expectException(HybridProvisioningAuthException::class);
		$oUser = $this->CallProfileSynchronizationAndValidateProfilesAttachedAfterwhile($oUserProfile, null);

		self::assertEquals('disabled', $oUser->Get('status'));
	}

	public function testSynchronizeProfilesWithPartialMatchingWithExistingItopProfiles()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', ['Portal user']);
		$this->InitializeGroupsToProfile($this->sLoginMode, ["sp_id1" => "unexisting_itop_profile1", "sp_id2" => "Configuration Manager"]);

		$oUserProfile = new Profile();
		$oUserProfile->data['groups'] = ['sp_id1', 'sp_id2'];

		$this->CallProfileSynchronizationAndValidateProfilesAttachedAfterwhile($oUserProfile, ['Configuration Manager']);
	}

	public function testSynchronizeProfilesAndSSOShouldFailTryingToAttachConfiguredDefaultProfilesNotExistingInItop()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', ['Wrong iTop Profile']);

		$oUserProfile = new Profile();
		$this->expectExceptionMessage("no valid URP_Profile to attach to user");
		$this->expectException(HybridProvisioningAuthException::class);
		$oUser = $this->CallProfileSynchronizationAndValidateProfilesAttachedAfterwhile($oUserProfile, null);

		self::assertEquals('disabled', $oUser->Get('status'));
	}

	public function testSynchronizeProfilesMatchingAndProvisioningOkAtUserCreationWithoutAnyGroupToProfileMatchingTableConfigured()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', ['Portal user']);
		$this->InitializeGroupsToProfile($this->sLoginMode, null);

		$oUserProfile = new Profile();
		$oUserProfile->data['groups'] = ["Configuration Manager", "Administrator", "Portal power user"];
		$this->CallProfileSynchronizationAndValidateProfilesAttachedAfterwhile($oUserProfile, ["Administrator", "Configuration Manager", "Portal power user"]);
	}

	public function testSynchronizeProfilesMatchingAndProvisioningOkAtUserCreation()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', ['Portal user']);
		$this->InitializeGroupsToProfile($this->sLoginMode, ["sp_id1" => "Configuration Manager", "sp_id2" => ["Administrator", "Portal power user"]]);

		$oUserProfile = new Profile();
		$oUserProfile->data['groups'] = ['sp_id1', 'sp_id2'];
		$this->CallProfileSynchronizationAndValidateProfilesAttachedAfterwhile($oUserProfile, ["Administrator", "Configuration Manager", "Portal power user"]);
	}

	public function testSynchronizeProfilesMatchingAndProvisioningOkAtUserCreationWithIdpResponseExplode()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', ['Portal user']);
		$this->Configure($this->sLoginMode, 'profiles_idp_separator', ',');
		$this->InitializeGroupsToProfile($this->sLoginMode, ["sp_id1" => "Configuration Manager", "sp_id2" => ["Administrator", "Portal power user"]]);

		$oUserProfile = new Profile();
		$oUserProfile->data['groups'] = 'sp_id1, sp_id2';
		$this->CallProfileSynchronizationAndValidateProfilesAttachedAfterwhile($oUserProfile, ["Administrator", "Configuration Manager", "Portal power user"]);
	}

	public function testSynchronizeProfilesCaseInsensitiveMatchingAndProvisioningOkAtUserCreation()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', ['Portal user']);
		$this->InitializeGroupsToProfile($this->sLoginMode, ["sp_id1" => "Configuration Manager", "sp_id2" => ["administrator", "portal power user"]]);

		$oUserProfile = new Profile();
		$oUserProfile->data['groups'] = ['sp_id1', 'sp_id2'];
		$this->CallProfileSynchronizationAndValidateProfilesAttachedAfterwhile($oUserProfile, ["Administrator", "Configuration Manager", "Portal power user"]);
	}

	public function testSynchronizeProfilesMatchingAndProvisioningOkAtUserCreationFromAnotherConfiguredIdpKey()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', ['Portal user']);
		$this->InitializeGroupsToProfile($this->sLoginMode, ["sp_id1" => "Configuration Manager", "sp_id2" => ["Administrator", "Portal power user"]]);
		$this->Configure($this->sLoginMode, 'profiles_idp_key', 'groups2');
		$oUserProfile = new Profile();
		$oUserProfile->data['groups2'] = ['sp_id1', 'sp_id2'];
		$this->CallProfileSynchronizationAndValidateProfilesAttachedAfterwhile($oUserProfile, ["Administrator", "Configuration Manager", "Portal power user"]);
	}

	public function testSynchronizeProfilesAndSSOShouldFailIfUserHasNoMoreProfileAtRefresh()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', ['Administrator']);
		$this->InitializeGroupsToProfile($this->sLoginMode, ["sp_id1" => "unexisting itop profile"]);

		$oUserProfile = new Profile();
		$oUserProfile->data['groups'] = ['sp_id1'];
		$sEmail = $this->sUniqId."@test.fr";

		$aInitialProfileNames = [
			"Configuration Manager", //to remove after provisioning update
			"Change Approver", //to keep
		];

		try {
			$oUser = $this->CreateExternalUserWithProfilesAndAllowedOrgs($sEmail, $aInitialProfileNames);
			$aProviderConf = \Combodo\iTop\HybridAuth\Config::GetProviderConf($this->sLoginMode);
			ProvisioningService::GetInstance()->SynchronizeProfiles($this->sLoginMode, $sEmail, $oUser, $oUserProfile, $aProviderConf, "");
			$this->fail("SSO should have failed with HybridProvisioningAuthException");
		} catch (HybridProvisioningAuthException $e) {
			$this->assertEquals("no valid URP_Profile to attach to user", $e->getMessage());
			$this->assertUserProfiles($oUser, ['Administrator'], "When no profile found SSO should raise an exception and user end up with default profiles afterwhile");
		}
	}

	public function testSynchronizeProfilesOk_UserUpdateWithoutAnyGroupToProfileMatchingTableConfigured()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', ['Administrator']);
		$this->InitializeGroupsToProfile($this->sLoginMode, null);

		$oUserProfile = new Profile();
		$oUserProfile->data['groups'] = ['Portal user', "Change Approver"];
		$sEmail = $this->sUniqId."@test.fr";

		$aInitialProfileNames = [
			"Configuration Manager", //to remove after provisioning update
			"Change Approver", //to keep
		];
		$oUser = $this->CreateExternalUserWithProfilesAndAllowedOrgs($sEmail, $aInitialProfileNames);

		$aProviderConf = \Combodo\iTop\HybridAuth\Config::GetProviderConf($this->sLoginMode);
		ProvisioningService::GetInstance()->SynchronizeProfiles($this->sLoginMode, $sEmail, $oUser, $oUserProfile, $aProviderConf, "");
		$this->assertUserProfiles($oUser, ['Portal user', "Change Approver"]);
	}

	public function testSynchronizeProfilesOk_UserUpdate()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', ['Administrator']);
		$this->InitializeGroupsToProfile($this->sLoginMode, ["sp_id1" => "Change Approver", "sp_id2" => "Portal user"]);

		$oUserProfile = new Profile();
		$oUserProfile->data['groups'] = ['sp_id1', 'sp_id2'];
		$sEmail = $this->sUniqId."@test.fr";

		$aInitialProfileNames = [
			"Configuration Manager", //to remove after provisioning update
			"Change Approver", //to keep
		];
		$oUser = $this->CreateExternalUserWithProfilesAndAllowedOrgs($sEmail, $aInitialProfileNames);

		$aProviderConf = \Combodo\iTop\HybridAuth\Config::GetProviderConf($this->sLoginMode);
		ProvisioningService::GetInstance()->SynchronizeProfiles($this->sLoginMode, $sEmail, $oUser, $oUserProfile, $aProviderConf, "");
		$this->assertUserProfiles($oUser, ['Portal user', "Change Approver"]);
	}

	public function testSynchronizeProfilesOk_UserUpdateFromAnotherIdpKey()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', ['Administrator']);
		$this->InitializeGroupsToProfile($this->sLoginMode, ["sp_id1" => "Change Approver", "sp_id2" => "Portal user"]);
		$this->Configure($this->sLoginMode, 'profiles_idp_key', 'groups2');

		$oUserProfile = new Profile();
		$oUserProfile->data['groups2'] = ['sp_id1', 'sp_id2'];
		$sEmail = $this->sUniqId."@test.fr";

		$aInitialProfileNames = [
			"Configuration Manager", //to remove after provisioning update
			"Change Approver", //to keep
		];
		$oUser = $this->CreateExternalUserWithProfilesAndAllowedOrgs($sEmail, $aInitialProfileNames);

		$aProviderConf = \Combodo\iTop\HybridAuth\Config::GetProviderConf($this->sLoginMode);
		ProvisioningService::GetInstance()->SynchronizeProfiles($this->sLoginMode, $sEmail, $oUser, $oUserProfile, $aProviderConf, "");
		$this->assertUserProfiles($oUser, ['Portal user', "Change Approver"]);
	}
}
