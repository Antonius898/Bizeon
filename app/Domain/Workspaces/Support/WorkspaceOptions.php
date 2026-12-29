<?php

namespace App\Domain\Workspaces\Support;

use DateTimeZone;
use Locale;
use ResourceBundle;

class WorkspaceOptions
{
    public const string SLUG_REGEX = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    /**
     * Slugs reserved for system routes, auth endpoints, and tenant URL prefixes.
     *
     * @var list<string>
     */
    public const array RESERVED_SLUGS = [
        'admin',
        'api',
        'app',
        'auth',
        'billing',
        'confirm-password',
        'create',
        'dashboard',
        'email',
        'forgot-password',
        'health',
        'home',
        'invitations',
        'login',
        'logout',
        'notifications',
        'onboarding',
        'passkeys',
        'password',
        'platform',
        'privacy',
        'register',
        'reset-password',
        'settings',
        'setup',
        'support',
        'terms',
        'two-factor',
        'up',
        'user',
        'verify-email',
        'w',
        'workspace',
        'workspaces',
    ];

    /**
     * Non-circulating / synthetic ISO 4217 codes excluded from workspace currencies.
     *
     * @var list<string>
     */
    private const array EXCLUDED_CURRENCIES = [
        'XAG',
        'XAU',
        'XBA',
        'XBB',
        'XBC',
        'XBD',
        'XDR',
        'XPD',
        'XPT',
        'XSU',
        'XTS',
        'XUA',
        'XXX',
    ];

    /**
     * Priority currency codes surfaced first in onboarding selectors.
     *
     * @var list<string>
     */
    private const array COMMON_CURRENCIES = [
        'USD',
        'EUR',
        'GBP',
        'IDR',
        'SGD',
        'MYR',
        'AUD',
        'CAD',
        'JPY',
        'INR',
    ];

    public static function isReservedSlug(string $slug): bool
    {
        return in_array(strtolower(trim($slug)), self::RESERVED_SLUGS, true);
    }

    /**
     * Provisional ISO 4217 validation using ICU currency data while excluding
     * known synthetic/metal codes. A finalized launch currency allowlist remains
     * an open business decision in docs/PRD.md.
     */
    public static function isValidCurrency(string $code): bool
    {
        if (preg_match('/^[A-Z]{3}$/', $code) !== 1) {
            return false;
        }

        if (in_array($code, self::EXCLUDED_CURRENCIES, true)) {
            return false;
        }

        return array_key_exists($code, self::currencyMap());
    }

    public static function isValidCountryCode(string $code): bool
    {
        if (preg_match('/^[A-Z]{2}$/', $code) !== 1) {
            return false;
        }

        if ($code === 'ZZ') {
            return false;
        }

        return array_key_exists($code, self::countryMap());
    }

    public static function isValidTimezone(string $timezone): bool
    {
        return in_array($timezone, DateTimeZone::listIdentifiers(), true);
    }

    public static function isValidLocale(string $locale): bool
    {
        if (preg_match('/^[a-z]{2,3}(?:-[A-Za-z]{4})?(?:-[A-Z]{2})?$/', $locale) !== 1) {
            return false;
        }

        $parsed = Locale::parseLocale($locale);
        $language = $parsed['language'] ?? null;

        if (! is_string($language) || $language === '' || ! self::isValidLanguageCode($language)) {
            return false;
        }

        $region = $parsed['region'] ?? null;

        if (is_string($region) && $region !== '' && ! self::isValidCountryCode($region)) {
            return false;
        }

        return true;
    }

    private static function isValidLanguageCode(string $language): bool
    {
        $bundle = ResourceBundle::create('en', 'ICUDATA-lang');
        $languages = $bundle instanceof ResourceBundle ? $bundle->get('Languages') : null;

        if (! $languages instanceof ResourceBundle) {
            return in_array($language, ['en', 'id', 'ms', 'de', 'fr', 'es', 'ja'], true);
        }

        $displayName = $languages->get($language);

        return is_string($displayName) && $displayName !== '';
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function businessTypes(): array
    {
        return [
            ['value' => 'retail', 'label' => 'Retail store'],
            ['value' => 'wholesale', 'label' => 'Wholesale & distribution'],
            ['value' => 'retail_and_wholesale', 'label' => 'Retail & wholesale'],
            ['value' => 'other', 'label' => 'Other product business'],
        ];
    }

    /**
     * @return list<string>
     */
    public static function businessTypeValues(): array
    {
        return array_column(self::businessTypes(), 'value');
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function currencyOptions(): array
    {
        $map = self::currencyMap();
        $common = [];
        $others = [];

        foreach ($map as $code => $label) {
            $item = ['value' => $code, 'label' => "{$code} - {$label}"];

            if (in_array($code, self::COMMON_CURRENCIES, true)) {
                $common[$code] = $item;
            } else {
                $others[] = $item;
            }
        }

        $sortedCommon = [];
        foreach (self::COMMON_CURRENCIES as $preferred) {
            if (isset($common[$preferred])) {
                $sortedCommon[] = $common[$preferred];
            }
        }

        usort($others, static fn (array $a, array $b): int => strcmp($a['value'], $b['value']));

        return [...$sortedCommon, ...$others];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function countryOptions(): array
    {
        $options = [];

        foreach (self::countryMap() as $code => $name) {
            $options[] = ['value' => $code, 'label' => "{$name} ({$code})"];
        }

        usort($options, static fn (array $a, array $b): int => strcmp($a['label'], $b['label']));

        return $options;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function timezoneOptions(): array
    {
        $options = [];

        foreach (DateTimeZone::listIdentifiers() as $identifier) {
            $options[] = ['value' => $identifier, 'label' => str_replace('_', ' ', $identifier)];
        }

        return $options;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function localeOptions(): array
    {
        return [
            ['value' => 'en-US', 'label' => 'English (United States) - en-US'],
            ['value' => 'en-GB', 'label' => 'English (United Kingdom) - en-GB'],
            ['value' => 'en-SG', 'label' => 'English (Singapore) - en-SG'],
            ['value' => 'en-AU', 'label' => 'English (Australia) - en-AU'],
            ['value' => 'en-CA', 'label' => 'English (Canada) - en-CA'],
            ['value' => 'id-ID', 'label' => 'Indonesian (Indonesia) - id-ID'],
            ['value' => 'ms-MY', 'label' => 'Malay (Malaysia) - ms-MY'],
            ['value' => 'de-DE', 'label' => 'German (Germany) - de-DE'],
            ['value' => 'fr-FR', 'label' => 'French (France) - fr-FR'],
            ['value' => 'es-ES', 'label' => 'Spanish (Spain) - es-ES'],
            ['value' => 'ja-JP', 'label' => 'Japanese (Japan) - ja-JP'],
        ];
    }

    /**
     * Provisional ICU currency catalog; retains historical entries present in ICU
     * outside EXCLUDED_CURRENCIES until product defines a strict launch list.
     *
     * @return array<string, string>
     */
    private static function currencyMap(): array
    {
        $bundle = ResourceBundle::create('en', 'ICUDATA-curr');
        $currencies = $bundle instanceof ResourceBundle ? $bundle->get('Currencies') : null;

        if (! $currencies instanceof ResourceBundle) {
            return [
                'USD' => 'US Dollar',
                'EUR' => 'Euro',
                'GBP' => 'British Pound',
                'IDR' => 'Indonesian Rupiah',
                'SGD' => 'Singapore Dollar',
            ];
        }

        $result = [];

        foreach ($currencies as $code => $entry) {
            if (! is_string($code) || preg_match('/^[A-Z]{3}$/', $code) !== 1) {
                continue;
            }

            if (in_array($code, self::EXCLUDED_CURRENCIES, true)) {
                continue;
            }

            $displayName = $entry instanceof ResourceBundle ? $entry->get(1) : null;
            $result[$code] = is_string($displayName) && $displayName !== '' ? $displayName : $code;
        }

        return $result;
    }

    /**
     * @return array<string, string>
     */
    private static function countryMap(): array
    {
        $bundle = ResourceBundle::create('en', 'ICUDATA-region');
        $countries = $bundle instanceof ResourceBundle ? $bundle->get('Countries') : null;

        if (! $countries instanceof ResourceBundle) {
            return [
                'US' => 'United States',
                'GB' => 'United Kingdom',
                'ID' => 'Indonesia',
                'SG' => 'Singapore',
            ];
        }

        $result = [];

        foreach ($countries as $code => $name) {
            if (! is_string($code) || preg_match('/^[A-Z]{2}$/', $code) !== 1 || $code === 'ZZ') {
                continue;
            }

            if (is_string($name) && $name !== '') {
                $result[$code] = $name;
            }
        }

        return $result;
    }
}
