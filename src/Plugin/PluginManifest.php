<?php declare(strict_types=1);
/*
 * This file is part of Galactic-Shrine\Odyssey.
 *
 * Copyright (c) Galactic-Shrine <support@galactic-shrine.com> and Contributors
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 *
 */
namespace GalacticShrine\Odyssey\Plugin;

/**
 * Data-only plugin descriptor. Parsing JSON never loads or executes PHP.
 * Callback registration must be performed explicitly by trusted application code.
 * 
 * Descripteur de plugin uniquement basé sur les données. L'analyse JSON ne charge ni n'exécute de PHP.
 * L'enregistrement des callbacks doit être effectué explicitement par le code de l'application de confiance.
 */
final readonly class PluginManifest {

    /** 
     * @param array<string,string> $Dependencies
     * @param array<string,array{type:string,default?:string|int|bool}> $SettingsSchema 
     */
    public function __construct(
        public string $Name, public string $Version, public string $PhpConstraint = '^8.4', public string $OdysseyConstraint = '^0.1',
        public array $Dependencies = [], public array $SettingsSchema = [],
    ) {

        self::CheckName($Name);
        VersionConstraint::Normalize($Version);
        VersionConstraint::Satisfies(PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION, $PhpConstraint);
        VersionConstraint::Satisfies('0.1.0', $OdysseyConstraint);

        foreach ($Dependencies as $Dependency => $Constraint) {

            self::CheckName($Dependency);

            if ($Dependency === $Name || !is_string($Constraint)) {

                throw new \InvalidArgumentException('Invalid plugin dependency.');
            }

            VersionConstraint::Satisfies('0.0.0', $Constraint);
        }

        foreach ($SettingsSchema as $Key => $Definition) {

            if (!is_string($Key) || preg_match('/\A[a-z][a-z0-9_]*\z/D', $Key) !== 1
                || !is_array($Definition) || !in_array($Definition['type'] ?? null, ['string', 'integer', 'boolean'], true)
                || array_diff(array_keys($Definition), ['type', 'default']) !== []) {

                throw new \InvalidArgumentException('Invalid plugin setting specification.');
            }

            if (array_key_exists('default', $Definition)) {

                self::CheckValue($Definition['type'], $Definition['default']);
            }
        }
    }

    /** @param array<string,mixed> $Data */
    public static function FromArray(array $Data): self {

        if (array_diff(array_keys($Data), ['name', 'version', 'requires', 'settings']) !== []) {

            throw new \InvalidArgumentException('Unknown plugin manifest fields.');
        }

        $Requires = $Data['requires'] ?? [];

        if (!is_array($Requires) || array_diff(array_keys($Requires), ['php', 'odyssey', 'plugins']) !== []) {

            throw new \InvalidArgumentException('Invalid plugin requirements.');
        }

        $Dependencies = $Requires['plugins'] ?? [];
        $Settings = $Data['settings'] ?? [];

        if (!is_string($Data['name'] ?? null) || !is_string($Data['version'] ?? null)
            || !is_string($Requires['php'] ?? '^8.4') || !is_string($Requires['odyssey'] ?? '^0.1')
            || !is_array($Dependencies) || array_is_list($Dependencies) && $Dependencies !== []
            || !is_array($Settings) || array_is_list($Settings) && $Settings !== []) {

            throw new \InvalidArgumentException('Invalid plugin manifest value types.');
        }
        
        return new self($Data['name'], $Data['version'], $Requires['php'] ?? '^8.4',
            $Requires['odyssey'] ?? '^0.1', $Dependencies, $Settings);
    }

    public static function FromJson(string $Json): self {

        if (strlen($Json) > 65536) {
            
            throw new \InvalidArgumentException('Plugin manifest too large.');
        }

        $Data = json_decode($Json, true, 64, JSON_THROW_ON_ERROR);

        if (!is_array($Data) || array_is_list($Data)) {

            throw new \InvalidArgumentException('Plugin manifest must be a JSON object.');
        }

        return self::FromArray($Data);
    }

    public function IsCompatible(?string $PhpVersion = null, string $OdysseyVersion = '0.1.0'): bool {

        return VersionConstraint::Satisfies($PhpVersion ?? PHP_VERSION, $this->PhpConstraint)
            && VersionConstraint::Satisfies($OdysseyVersion, $this->OdysseyConstraint);
    }

    /** 
     * @param array<string,mixed> $Values
     * @return array<string,string|int|bool>
     */
    public function ValidateSettings(array $Values): array {

        if (array_diff(array_keys($Values), array_keys($this->SettingsSchema)) !== []) {

            throw new \InvalidArgumentException('Unknown plugin configuration key.');
        }

        $Result = [];

        foreach ($this->SettingsSchema as $Key => $Definition) {

            if (!array_key_exists($Key, $Values) && !array_key_exists('default', $Definition)) { continue; }

            $Value = array_key_exists($Key, $Values) ? $Values[$Key] : ($Definition['default'] ?? null);
            self::CheckValue($Definition['type'], $Value);
            $Result[$Key] = $Value;
        }

        return $Result;
    }

    public static function CheckName(string $Name): void {

        if (strlen($Name) > 100 || preg_match('/\A[a-z][a-z0-9_.-]*\z/D', $Name) !== 1) {

            throw new \InvalidArgumentException('Invalid plugin identifier.');
        }
    }

    private static function CheckValue(string $Type, mixed $Value): void {

        $Valid = match ($Type) {

            'string' => is_string($Value) && strlen($Value) <= 4096,
            'integer' => is_int($Value),
            'boolean' => is_bool($Value),
            default => false,
        };

        if (!$Valid) {
            
            throw new \InvalidArgumentException('Invalid plugin setting type or size.');
        }
    }
}
