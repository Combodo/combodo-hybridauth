<?php

namespace Combodo\iTop\HybridAuth;

use Hybridauth\Provider\Google;
use Hybridauth\Provider\MicrosoftGraph;
use IssueLog;
use MetaModel;
use utils;

class Config
{
	public static ?\Config $oConfig = null;

	public static function GetHybridConfig(bool $bFilterHidden = false)
	{
		$aConfig = [];
		$aConfig['callback'] = utils::GetAbsoluteUrlModulesRoot().'combodo-hybridauth/landing.php';
		$aConfig['providers'] = self::Get('providers', [], $bFilterHidden);

		return $aConfig;
	}

	/**
	 * @return array
	 * @since 1.2.6: N°8235 - consent form always proposed on Google/MSGraph side even if still connected
	 */
	public static function GetAuthenticatedHybridConfig(): array
	{
		$aConfig = self::GetHybridConfig();

		$aProvidersToFix = ['MicrosoftGraph', 'Google'];
		$aProviderClassesToFix = [Google::class, MicrosoftGraph::class];
		foreach ($aConfig['providers'] as $sProvider => $aProviderConf) {
			if (array_key_exists('authorize_url_parameters', $aProviderConf)) {
				//itop conf already provides authorize_url_parameters: do not touch it
				continue;
			}

			$bFixRequired = false;
			if (array_key_exists('adapter', $aProviderConf)) {
				$sAdapterClass = $aProviderConf['adapter'] ?? '';
				if (class_exists($sAdapterClass)) {
					foreach ($aProviderClassesToFix as $sClassToCheck) {
						if ($sAdapterClass === $sClassToCheck) {
							$bFixRequired = true;
							break;
						}
					}
				}

				if (!$bFixRequired) {
					continue;
				}
			}

			if (!$bFixRequired && !in_array($sProvider, $aProvidersToFix)) {
				continue;
			}

			$aConfig['providers'][$sProvider]['authorize_url_parameters'] = ['prompt' => ''];
		}

		return $aConfig;
	}

	/**
	 * Configure OpenID specific provider. if needed, it adds/removes allowed login mode.
	 *
	 * @param array $aProvidersConfig Complete "providers" setting for the module
	 * @param string $sSelectedSP Service provider to enable/disable
	 * @param bool $bEnabled Whether $sSelectedSP must be enabled or disabled
	 *
	 * @since 1.2.0
	 */
	public static function SetHybridConfig(array $aProvidersConfig, string $sSelectedSP, bool $bEnabled)
	{
		IssueLog::Info(
			'SetHybridConfig',
			HybridAuthLoginExtension::LOG_CHANNEL,
			[
				'aProviderConf' => $aProvidersConfig,
				'sSelectedSP' => $sSelectedSP,
				'bEnabled' => $bEnabled,
			]
		);

		self::GetConfig()->SetModuleSetting('combodo-hybridauth', 'providers', $aProvidersConfig);

		$sLoginMode = "hybridauth-$sSelectedSP";
		$aAllowedLoginTypes = self::GetConfig()->GetAllowedLoginTypes();
		if (in_array($sLoginMode, $aAllowedLoginTypes)) {
			if (!$bEnabled) {
				//remove login mode
				foreach ($aAllowedLoginTypes as $i => $sCurrentLoginMode) {
					if ($sCurrentLoginMode === $sLoginMode) {
						unset($aAllowedLoginTypes[$i]);
						break;
					}
				}
				self::GetConfig()->SetAllowedLoginTypes($aAllowedLoginTypes);
			}
		} else {
			if ($bEnabled) {
				//add login mode
				$aAllowedLoginTypes[] = $sLoginMode;
				self::GetConfig()->SetAllowedLoginTypes($aAllowedLoginTypes);
			}
		}
	}

	public static function Get($sName, $default = [], bool $bFilterHidden = false)
	{
		if ($bFilterHidden) {
			return self::GetConfig()->GetModuleSetting('combodo-hybridauth', $sName, $default);
		}

		$aHiddenValues = self::GetConfig()->GetModuleSetting('combodo-hybridauth-hidden', $sName);
		$aVisibleValues = self::GetConfig()->GetModuleSetting('combodo-hybridauth', $sName, $default);

		if (is_null($aHiddenValues)) {
			return $aVisibleValues;
		}

		if (! is_array($aHiddenValues) && ! is_array($aVisibleValues)) {
			return $aHiddenValues;
		}

		if (! is_array($aHiddenValues)) {
			return $aVisibleValues;
		}

		if (! is_array($aVisibleValues)) {
			return $aHiddenValues;
		}

		return $aVisibleValues + $aHiddenValues;
	}

	public static function ListProviders()
	{
		$aLoginModules = [];
		$aProviders = self::Get('providers');
		foreach ($aProviders as $sName => $aProvider) {
			$aLoginModules[$sName] = $aProvider['enabled'] ?? false;
		}

		return $aLoginModules;
	}

	/**
	 * @param string|null $sLoginMode
	 *
	 * @return bool
	 */
	public static function IsLoginModeSupported(?string $sLoginMode): bool
	{
		if (is_null($sLoginMode) || !utils::StartsWith($sLoginMode, 'hybridauth-')) {
			return false;
		}

		$aAllowedModes = self::GetConfig()->GetAllowedLoginTypes();
		if (!in_array($sLoginMode, $aAllowedModes)) {
			IssueLog::Warning("Login mode not allowed in ".ITOP_APPLICATION_SHORT." configuration", HybridAuthLoginExtension::LOG_CHANNEL, ['sLoginMode' => $sLoginMode]);

			return false;
		}

		$aConfiguredModes = static::ListProviders();
		foreach ($aConfiguredModes as $sProvider => $bEnabled) {
			$sConfiguredMode = "hybridauth-$sProvider";
			if ($sConfiguredMode === $sLoginMode) {
				if ($bEnabled) {
					return true;
				}

				//login_mode forced and not enabled. exit to stop login automata
				IssueLog::Error("Allowed login_mode forced without being properly properly enabled. Please check combodo-hybridauth section in iTop configuration.", HybridAuthLoginExtension::LOG_CHANNEL, ['sLoginMode' => $sLoginMode]);
				throw new \Exception("Login modes configuration needs to be fixed.");
			}
		}

		//login_mode forced and not configured. exit to stop login automata
		IssueLog::Error(
			"Allowed login_mode forced forced without being configured. Please check combodo-hybridauth section in iTop configuration.",
			HybridAuthLoginExtension::LOG_CHANNEL,
			['sLoginMode' => $sLoginMode]
		);
		throw new \Exception("Login modes configuration needs to be fixed.");
	}

	public static function GetProviderConf(?string $sLoginMode): ?array
	{
		$aProviderConfList = static::Get('providers');
		foreach ($aProviderConfList as $sProvider => $aCurrentConf) {
			$sConfiguredMode = "hybridauth-$sProvider";
			if ($sConfiguredMode === $sLoginMode) {
				return $aCurrentConf;
			}
		}

		return null;
	}

	public static function GetDebug(string $sProviderName): bool
	{
		if (static::Get('debug')) {
			return true;
		}

		$aCurrentProviderConf = self::GetProviderConf("hybridauth-$sProviderName");
		if (is_null($aCurrentProviderConf)) {
			return false;
		}

		return $aCurrentProviderConf['debug'] ?? false;
	}

	public static function IsOptionEnabled(string $sLoginMode, string $sOption): bool
	{
		if (static::Get($sOption)) {
			return true;
		}

		$aCurrentProviderConf = self::GetProviderConf($sLoginMode);
		if (is_null($aCurrentProviderConf)) {
			return false;
		}

		return $aCurrentProviderConf[$sOption] ?? false;
	}

	public static function GetSynchroProfiles(string $sLoginMode): array
	{
		//from provider specific conf
		$aCurrentProviderConf = self::GetProviderConf($sLoginMode);
		if (null !== $aCurrentProviderConf) {
			$aDefaultProfiles = $aCurrentProviderConf['default_profiles'] ?? null;
			if (! is_null($aDefaultProfiles) && is_array($aDefaultProfiles)) {
				return $aDefaultProfiles;
			}
		}

		//from global conf
		$aDefaultProfiles = static::Get('default_profiles', null);
		if (! is_null($aDefaultProfiles) && is_array($aDefaultProfiles)) {
			return $aDefaultProfiles;
		}

		//from legacy default_profile conf (one profile only)
		return [self::GetLegacySynchroProfile($sLoginMode)];
	}

	public static function GetLegacySynchroProfile(string $sLoginMode): string
	{
		$aCurrentProviderConf = self::GetProviderConf($sLoginMode);
		if (null !== $aCurrentProviderConf) {
			$sDefaultProfile = $aCurrentProviderConf['default_profile'] ?? null;
			if (utils::IsNotNullOrEmptyString($sDefaultProfile)) {
				return $sDefaultProfile;
			}
		}

		$sDefaultProfile = static::Get('default_profile', 'Portal User');
		if (utils::IsNotNullOrEmptyString($sDefaultProfile)) {
			return $sDefaultProfile;
		}

		return 'Portal User';
	}

	public static function GetDefaultOrg(string $sLoginMode): string
	{
		$aCurrentProviderConf = self::GetProviderConf($sLoginMode);
		if (null !== $aCurrentProviderConf) {
			$sDefaultOrg = $aCurrentProviderConf['default_organization'] ?? null;
			if (utils::IsNotNullOrEmptyString($sDefaultOrg)) {
				return $sDefaultOrg;
			}
		}

		return static::Get('default_organization', '');
	}

	public static function GetDefaultAllowedOrgs(string $sLoginMode): array
	{
		$aCurrentProviderConf = self::GetProviderConf($sLoginMode);
		if (null !== $aCurrentProviderConf) {
			$aDefaulAllowedOrgs = $aCurrentProviderConf['default_allowed_orgs'] ?? null;
			if (is_array($aDefaulAllowedOrgs)) {
				return $aDefaulAllowedOrgs;
			}
		}

		$aDefaulAllowedOrgs = static::Get('default_allowed_orgs');
		if (is_array($aDefaulAllowedOrgs)) {
			return $aDefaulAllowedOrgs;
		}

		return [];
	}

	public static function GetIdpKey(string $sLoginMode, string $sField, ?string $sDefaultValue): ?string
	{
		$aCurrentProviderConf = self::GetProviderConf($sLoginMode);
		if (null !== $aCurrentProviderConf) {
			return $aCurrentProviderConf[$sField] ?? $sDefaultValue;
		}

		return $sDefaultValue;
	}

	/**
	 * @param string $sLoginMode
	 * @param string $sField
	 * @param string $sDefaultValue
	 *
	 * @return string|array
	 */
	public static function GetIdpSearchKey(string $sLoginMode, string $sField, string $sDefaultValue)
	{
		$aCurrentProviderConf = self::GetProviderConf($sLoginMode);
		if (null !== $aCurrentProviderConf) {
			return $aCurrentProviderConf[$sField] ?? $sDefaultValue;
		}

		return $sDefaultValue;
	}

	private static function GetConfig(): \Config
	{
		if (is_null(self::$oConfig)) {
			self::$oConfig = MetaModel::GetConfig();
		}

		return self::$oConfig;
	}
}
