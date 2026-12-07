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
use Combodo\iTop\HybridAuth\Test\Provider\ServiceProviderMock;
use Combodo\iTop\Test\UnitTest\ItopDataTestCase;
use DBObjectSearch;
use DBObjectSet;
use Hybridauth\User\Profile;
use MetaModel;
use Person;
use UserExternal;

class AbstractTestHybridauth extends ItopDataTestCase
{
	protected $sLoginMode;
	protected $sUniqId;

	protected function setUp(): void
	{
		parent::setUp();

		Config::$oConfig = new \Config();

		$this->RequireOnceItopFile('env-production/combodo-hybridauth/vendor/autoload.php');
		$this->RequireOnceItopFile('env-production/combodo-oauth2-client/vendor/autoload.php');
		$this->RequireOnceUnitTestFile('../Provider/ServiceProviderMock.php');

		$sPath = __DIR__.'/Provider/ServiceProviderMock.php';
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'oauth_test_class_path', $sPath);

		$_SESSION = [];
		$this->sUniqId = "OpenID".uniqid();

		$sSsoMode = 'ServiceProviderMock';

		$aCurrentModuleSettings = Config::$oConfig->GetModuleSetting('combodo-hybridauth', 'providers', []);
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

		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'providers', $aServiceProviderConf);
		$this->sLoginMode = "hybridauth-".$sSsoMode;
		$this->InitLoginMode($this->sLoginMode);

		//no provisioning
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_user', false);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_contact', false);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'refresh_existing_user', false);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'refresh_existing_contact', false);

	}

	protected function InitLoginMode($sLoginMode)
	{
		$aAllowedLoginTypes = Config::$oConfig->GetAllowedLoginTypes();
		if (!in_array($sLoginMode, $aAllowedLoginTypes)) {
			$aAllowedLoginTypes[] = $sLoginMode;
			Config::$oConfig->SetAllowedLoginTypes($aAllowedLoginTypes);
		}
	}

	protected function tearDown(): void
	{
		parent::tearDown();

		Config::$oConfig = null;

		if (is_file(ServiceProviderMock::GetFileConfPath())) {
			@unlink(ServiceProviderMock::GetFileConfPath());
		}

		$_SESSION = [];
	}

	protected function CreateOrgAndGetName(?string $sCode = null): string
	{
		$sOrgName = $this->sUniqId.'_'.microtime();

		if (is_null($sCode)) {
			$this->createObject('Organization', [
				'name' => $sOrgName,
			]);
		} else {
			$this->createObject('Organization', [
				'name' => $sOrgName,
				'code' => $sCode,
			]);
		}

		return $sOrgName;
	}

	protected function CreatePersonByEmail($sEmail): Person
	{
		$oOrg = $this->CreateOrganization($this->sUniqId);

		/** @var Person $oPerson */
		$oPerson = $this->createObject('Person', [
			'name' => $sEmail,
			'first_name' => $sEmail,
			'email' => $sEmail,
			'org_id' => $oOrg->GetKey(),
		]);

		return $oPerson;
	}

	protected function Configure(string $sLoginMode, string $sKey, $value)
	{
		$aProviderConf = \Combodo\iTop\HybridAuth\Config::GetProviderConf($sLoginMode);
		$aProviderConf[$sKey] = $value;

		$aProviders = \Combodo\iTop\HybridAuth\Config::Get('providers');
		$aProviders[str_replace("hybridauth-", "", $sLoginMode)] = $aProviderConf;

		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'providers', $aProviders);
	}

	protected function InitializeGroupsToProfile(string $sLoginMode, $value)
	{
		$this->Configure($sLoginMode, 'groups_to_profiles', $value);
	}

	protected function InitializeGroupsToOrgs(string $sLoginMode, $value)
	{
		$this->Configure($sLoginMode, 'groups_to_orgs', $value);
	}

	protected function CreateExternalUserWithProfilesAndAllowedOrgs(string $sEmail, array $aProfileNames, array $aAllowedOrgIds = []): \UserExternal
	{
		$oProfilesSet = new \ormLinkSet(\UserExternal::class, 'profile_list', \DBObjectSet::FromScratch(\URP_UserProfile::class));
		foreach ($aProfileNames as $sProfileName) {
			$oLink = MetaModel::NewObject('URP_UserProfile', ['profileid' => self::$aURP_Profiles[$sProfileName], 'reason' => 'UNIT Tests']);
			$oProfilesSet->AddItem($oLink);
		}

		if (count($aAllowedOrgIds) > 0) {
			$oAllowedOrgSet = new \ormLinkSet(UserExternal::class, 'allowed_org_list', \DBObjectSet::FromScratch(\URP_UserOrg::class));

			foreach ($aAllowedOrgIds as $iOrgId) {
				$oLink = MetaModel::NewObject('URP_UserOrg', ['allowed_org_id' => $iOrgId, 'reason' => "WhateverReason"]);
				$oAllowedOrgSet->AddItem($oLink);
			}

			/** @var \UserExternal $oUser */
			$oUser = $this->createObject(UserExternal::class, [
				'login'        => $sEmail,
				'profile_list' => $oProfilesSet,
				'language' => 'FR FR',
				'allowed_org_list' => $oAllowedOrgSet,
			]);
		} else {
			/** @var \UserExternal $oUser */
			$oUser = $this->createObject(UserExternal::class, [
				'login'        => $sEmail,
				'profile_list' => $oProfilesSet,
				'language' => 'FR FR',
			]);
		}

		return $oUser;
	}

	protected function assertUserProfiles(\User $oUser, $aExpectedProfiles, $sMsg = "")
	{
		$oProfilesSearch = new DBObjectSearch('URP_Profiles');
		$oProfilesSearch->AllowAllData();
		$oProfilesSet = new DBObjectSet($oProfilesSearch);
		$aAllProfilNamesById = [];
		while ($oProfile = $oProfilesSet->Fetch()) {
			$aAllProfilNamesById[$oProfile->GetKey()] = $oProfile->GetName();
		}

		$oProfilesSet = $oUser->Get('profile_list');

		$aFoundProfileNames = [];
		while ($oProfile = $oProfilesSet->Fetch()) {
			$aFoundProfileNames[] = $aAllProfilNamesById[$oProfile->Get('profileid')];
		}
		sort($aExpectedProfiles);
		sort($aFoundProfileNames);
		$this->assertEquals($aExpectedProfiles, $aFoundProfileNames, $sMsg);
	}

	protected function CallProfileSynchronizationAndValidateProfilesAttachedAfterwhile(Profile $oUserProfile, $aExpectedProfile = ['Portal user']): \User
	{
		$sEmail = $this->sUniqId."@test.fr";
		$oUser = $this->CreateExternalUserWithProfilesAndAllowedOrgs($sEmail, ['Service Desk Agent']);

		$aProviderConf = \Combodo\iTop\HybridAuth\Config::GetProviderConf($this->sLoginMode);
		ProvisioningService::GetInstance()->SynchronizeProfiles($this->sLoginMode, $sEmail, $oUser, $oUserProfile, $aProviderConf, "");
		$oUser->DBWrite();
		$this->assertUserProfiles($oUser, $aExpectedProfile);
		return $oUser;
	}

	protected function CallAllowedOrgSynchronizationAndValidateAfterwhile(Profile $oUserProfile, $aExpectedOrgNames = [], $sPersonOrgId = '-1')
	{
		$sEmail = $this->sUniqId."@test.fr";
		$oUser = $this->CreateExternalUserWithProfilesAndAllowedOrgs($sEmail, ['Service Desk Agent']);

		$aProviderConf = \Combodo\iTop\HybridAuth\Config::GetProviderConf($this->sLoginMode);
		ProvisioningService::GetInstance()->SynchronizeAllowedOrgs($this->sLoginMode, $sEmail, $oUser, $oUserProfile, $aProviderConf, "");
		$oUser->DBWrite();
		$this->assertAllowedOrg($oUser, $aExpectedOrgNames);
	}

	protected function assertAllowedOrg(UserExternal $oUser, $aExpectedAllowedOrgs)
	{
		$oOrgSet = $oUser->Get('allowed_org_list');

		$aFoundOrgNames = [];
		while ($oOrg = $oOrgSet->Fetch()) {
			$iOrgId = $oOrg->Get('allowed_org_id');
			$oOrg = MetaModel::GetObject(\Organization::class, $iOrgId);
			$aFoundOrgNames[] = $oOrg->Get('name');
		}

		sort($aFoundOrgNames);
		sort($aExpectedAllowedOrgs);
		$this->assertEquals($aExpectedAllowedOrgs, $aFoundOrgNames);
	}
}
