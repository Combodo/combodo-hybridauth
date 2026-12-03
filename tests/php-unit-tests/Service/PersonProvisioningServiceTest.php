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

class PersonProvisioningServiceTest extends AbstractTestHybridauth
{
	public function testDoPersonProvisioning_PersonAlreadyExistsButNotUsed()
	{
		$sEmail = $this->sUniqId.'@test.fr';
		$this->CreatePersonByEmail($sEmail);

		$this->assertNull(
			ProvisioningService::GetInstance()->DoPersonProvisioning($this->sLoginMode, $sEmail, new Profile()),
			'Person already created; but not used during provisioning.'
		);
	}

	public function testDoPersonProvisioning_PersonAlreadyExistsAndUsed()
	{
		$sEmail = $this->sUniqId.'@test.fr';
		$oPerson = $this->CreatePersonByEmail($sEmail);

		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_contact', true);

		$oUserProfile = new Profile();
		$oUserProfile->email = $sEmail;
		$oFoundPerson = ProvisioningService::GetInstance()->DoPersonProvisioning($this->sLoginMode, $sEmail, $oUserProfile);
		$this->assertEquals($oPerson->GetKey(), $oFoundPerson->GetKey(), "Person already created; should return existing one in DB");
	}

	public function PersonEmailProvider()
	{
		return [
			'empty email' => [''],
			'null email' => [null],
		];
	}

	/**
	 * @dataProvider PersonEmailProvider
	 */
	public function testDoPersonProvisioning_PersonDoesNotExistAndIsNotCreated(?string $sEmail)
	{
		$oUserProfile = new Profile();
		$oUserProfile->email = $sEmail;
		$sAuthUser = $this->sUniqId;

		$this->assertNull(
			ProvisioningService::GetInstance()->DoPersonProvisioning($this->sLoginMode, $sAuthUser, $oUserProfile),
			'Person not created during provisioning.'
		);
	}

	public function testDoPersonProvisioningShouldCreatePersonWithEmailOnlyIfOtherFieldFromIdpAreMissing()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_contact', true);

		$sDefaultOrgName = $this->sUniqId;
		$oOrg = $this->CreateOrganization($sDefaultOrgName);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_organization', $sDefaultOrgName);

		$sEmail = $this->sUniqId."@test.fr";
		self::assertNull(LoginWebPage::FindPerson($sEmail));

		$oUserProfile = new Profile();
		$oUserProfile->email = $sEmail;
		$oReturnedCreatedPerson = ProvisioningService::GetInstance()->DoPersonProvisioning($this->sLoginMode, $sEmail, $oUserProfile);
		/** @var ?\Person $oFoundPerson */
		$oFoundPerson = LoginWebPage::FindPerson($sEmail);
		self::assertNotNull($oFoundPerson);
		$this->assertEquals($oFoundPerson->GetKey(), $oReturnedCreatedPerson->GetKey(), "Person creation OK");

		self::assertEquals($sEmail, $oFoundPerson->Get('first_name'));
		self::assertEquals($sEmail, $oFoundPerson->Get('name'));
		self::assertEquals($sEmail, $oFoundPerson->Get('email'));
		self::assertEquals($oOrg->GetKey(), $oFoundPerson->Get('org_id'));
		self::assertEquals('', $oFoundPerson->Get('phone'));
	}

	public function testDoPersonProvisioningShouldCreatePersonWithAllFieldsComingFromIdPResponse()
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_contact', true);

		$sDefaultOrgName = $this->sUniqId;
		$oOrg = $this->CreateOrganization($sDefaultOrgName);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_organization', $sDefaultOrgName);

		$sEmail = $this->sUniqId."@test.fr";
		self::assertNull(LoginWebPage::FindPerson($sEmail));

		$oProfileWithMostFields = new Profile();
		$oProfileWithMostFields->email = $this->sUniqId."@test.fr";
		$oProfileWithMostFields->firstName = 'firstNameA';
		$oProfileWithMostFields->lastName = 'lastNameA';
		$oProfileWithMostFields->phone = '456978';
		$oReturnedCreatedPerson = ProvisioningService::GetInstance()->DoPersonProvisioning($this->sLoginMode, $sEmail, $oProfileWithMostFields);

		/** @var ?\Person $oFoundPerson */
		$oFoundPerson = LoginWebPage::FindPerson($sEmail);
		self::assertNotNull($oFoundPerson);
		$this->assertEquals($oFoundPerson->GetKey(), $oReturnedCreatedPerson->GetKey(), "Person creation OK");

		self::assertEquals($oProfileWithMostFields->firstName, $oFoundPerson->Get('first_name'));
		self::assertEquals($oProfileWithMostFields->lastName, $oFoundPerson->Get('name'));
		self::assertEquals($sEmail, $oFoundPerson->Get('email'));
		self::assertEquals($oOrg->GetKey(), $oFoundPerson->Get('org_id'));
		self::assertEquals($oProfileWithMostFields->phone, $oFoundPerson->Get('phone'));
	}

	public function GetOrganizationForProvisioningProvider()
	{
		$sDefaultOrgName = 'IDP_ORG1'.uniqid();
		$sOrgName2 = 'IDP_ORG2'.uniqid();

		return [
			'no org returned by IdP' => [$sDefaultOrgName, $sOrgName2, null, $sDefaultOrgName],
			'unknown org returned by IdP/ fallback to default one' => [$sDefaultOrgName, $sOrgName2, "unknown_IDP_Org", $sDefaultOrgName],
			'use IdP org name ok/ use it' => [$sDefaultOrgName, $sOrgName2, $sOrgName2, $sOrgName2],
		];
	}

	/**
	 * @dataProvider GetOrganizationForProvisioningProvider
	 */
	public function testGetOrganizationForProvisioning(string $sDefaultOrgName, string $sOrgName2, ?string $sIdpOrgName, string $sExpectedOrgReturned)
	{
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_user', true);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_contact', true);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_organization', $sDefaultOrgName);

		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', ["Configuration Manager"]);

		$this->CreateOrganization($sDefaultOrgName);
		$this->CreateOrganization($sOrgName2);

		$sOrgName = $this->InvokeNonPublicMethod(ProvisioningService::class, 'GetOrganizationForProvisioning', ProvisioningService::GetInstance(), [$this->sLoginMode, $sIdpOrgName]);
		$this->assertEquals($sExpectedOrgReturned, $sOrgName);
	}

	public function testGetOrganizationForProvisioningFindOrgByAnotherItopAttributeThanName()
	{
		$sDefaultOrgName = 'IDP_ORG1'.uniqid();
		$this->CreateOrganization($sDefaultOrgName);

		$sOrgName2 = 'IDP_ORG2'.uniqid();
		$oOrg = $this->CreateOrganization($sOrgName2);
		$sCode = "MYCODE".uniqid();
		$oOrg->Set('code', $sCode);
		$oOrg->DBWrite();

		$this->Configure($this->sLoginMode, 'org_oql_search_field', 'code');
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_user', true);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'synchronize_contact', true);
		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_organization', $sDefaultOrgName);

		Config::$oConfig->SetModuleSetting('combodo-hybridauth', 'default_profiles', ["Configuration Manager"]);

		$sOrgName = $this->InvokeNonPublicMethod(ProvisioningService::class, 'GetOrganizationForProvisioning', ProvisioningService::GetInstance(), [$this->sLoginMode, $sCode]);
		$this->assertEquals($sOrgName2, $sOrgName);
	}
}
