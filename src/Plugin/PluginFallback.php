<?php declare(strict_types=1);

namespace GalacticShrine\Odyssey\Plugin;

/** [EN] Public reasons only. [FR] Motifs publics sans diagnostic technique. */
enum PluginFallback: string {

    case Disabled = 'disabled';
    case Maintenance = 'maintenance';
    case Removed = 'removed';

    public function Message(): string {

        return match ($this) {
            self::Disabled => 'Cette fonctionnalité est désactivée.',
            self::Maintenance => 'Cette fonctionnalité est temporairement indisponible pour maintenance.',
            self::Removed => 'Cette fonctionnalité n’est plus disponible.',
        };
    }
}
