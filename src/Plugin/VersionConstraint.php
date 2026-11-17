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
 * Small, deterministic subset of Composer's constraint notation.
 * Supports *, exact versions, ^, ~, >=, <=, >, < and comma-separated AND.
 * Prerelease identifiers and OR ranges are intentionally not supported in alpha.3.
 * 
 * Petit sous-ensemble déterministe de la notation de contrainte de Composer.
 * Prend en charge *, les versions exactes, ^, ~, >=, <=, >, < et les AND séparés par des virgules.
 * Les identifiants de préversion et les plages OR ne sont pas pris en charge dans alpha.3.
 */
final class VersionConstraint {

    public static function Satisfies(string $Version, string $Constraint): bool {

        $Version = self::Normalize($Version);

        if ($Constraint === '*') { return true; }

        if ($Constraint === '' || strlen($Constraint) > 160) {

            throw new \InvalidArgumentException('Invalid version constraint.');
        }

        foreach (explode(',', $Constraint) as $Term) {

            $Term = trim($Term);

            if (preg_match('/\A(\^|~|>=|<=|>|<|=)?\s*([0-9]+(?:\.[0-9]+){0,2})\z/D', $Term, $Match) !== 1) {

                throw new \InvalidArgumentException('Unsupported version constraint: ' . $Term);
            }

            $Operator = $Match[1] ?: '=';
            $Target = self::Normalize($Match[2]);

            if ($Operator === '^' || $Operator === '~') {

                $Parts = array_map('intval', explode('.', $Target));
                $OriginalParts = explode('.', $Match[2]);

                if ($Operator === '~') {

                    $Index = count($OriginalParts) === 1 ? 0 : 1;
                } else {

                    $Index = $Parts[0] !== 0 ? 0 : ($Parts[1] !== 0 ? 1 : 2);
                }

                $Upper = $Parts;
                $Upper[$Index]++;

                for ($I = $Index + 1; $I < 3; $I++) {

                    $Upper[$I] = 0;
                }

                if (version_compare($Version, $Target, '<') || version_compare($Version, implode('.', $Upper), '>=')) {

                    return false;
                }

                continue;
            }
            
            if (!version_compare($Version, $Target, $Operator === '=' ? '==' : $Operator)) {

                return false;
            }
        }
        
        return true;
    }

    public static function Normalize(string $Version): string {

        if (preg_match('/\A(?:0|[1-9][0-9]*)(?:\.(?:0|[1-9][0-9]*)){0,2}\z/D', $Version) !== 1) {

            throw new \InvalidArgumentException('Expected a stable numeric version (major.minor.patch).');
        }

        $Parts = explode('.', $Version);

        while (count($Parts) < 3) { $Parts[] = '0'; }

        return implode('.', $Parts);
    }
}
