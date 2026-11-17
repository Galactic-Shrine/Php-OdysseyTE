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

use GalacticShrine\Odyssey\Exception\TemplateException;

/**
 * Read-only compatibility assessment for release metadata supplied by a trusted source.
 * Does NOT fetch a URL, download packages, run Composer or execute plugin code.
 * 
 * Évaluation de compatibilité en lecture seule pour les métadonnées de publication fournies par une source fiable.
 * Ne récupère PAS une URL, ne télécharge pas de packages, n'exécute pas Composer et n'exécute pas de code de plugin.
 */
final readonly class PluginUpdateInspector {

    public function __construct(private PluginManager $Installed, private ?string $PhpVersion = null, private string $OdysseyVersion = '0.1.0') {

    }

    /** 
     * @param iterable<PluginManifest> $Releases
     * @return list<array{name:string,installed:string,available:string,compatible:bool,reason:string}> 
     */
    public function Check(iterable $Releases): array {

        $Results = [];

        foreach ($Releases as $Release) {

            if (!$Release instanceof PluginManifest) {

                throw new \InvalidArgumentException('Release metadata must be PluginManifest objects.');
            }

            try {
                
                $Current = $this->Installed->Manifest($Release->Name);
            }
            catch (TemplateException) { continue; }

            if (version_compare($Release->Version, $Current->Version, '<=')) { continue; }

            $Compatible = $Release->IsCompatible($this->PhpVersion, $this->OdysseyVersion);
            $Reason = $Compatible ? 'compatible' : 'platform_incompatible';

            if ($Compatible) {

                foreach ($Release->Dependencies as $Name => $Constraint) {

                    try {

                        $Dependency = $this->Installed->Manifest($Name);
                    }

                    catch (TemplateException) {

                        $Compatible = false;
                        $Reason = 'missing_dependency';
                        break;
                    }

                    if (!VersionConstraint::Satisfies($Dependency->Version, $Constraint)) {

                        $Compatible = false;
                        $Reason = 'dependency_version_incompatible';
                        break;
                    }
                }
            }

            if ($Compatible) {

                foreach ($this->Installed->Catalog() as $Dependent) {

                    $Constraint = $Dependent['dependencies'][$Release->Name] ?? null;

                    if ($Constraint !== null && !VersionConstraint::Satisfies($Release->Version, $Constraint)) {

                        $Compatible = false;
                        $Reason = 'dependent_version_incompatible';
                        break;
                    }
                }
            }

            $Results[] = [
                'name' => $Release->Name,
                'installed' => $Current->Version,
                'available' => $Release->Version,
                'compatible' => $Compatible,
                'reason' => $Reason,
            ];
        }

        usort($Results, static fn (array $A, array $B): int => [$A['name'], $A['available']] <=> [$B['name'], $B['available']]);
        
        return $Results;
    }
}
