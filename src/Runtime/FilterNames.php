<?php declare(strict_types=1);

namespace GalacticShrine\Odyssey\Runtime;

/** [EN] Filter identifiers only. [FR] Uniquement les identifiants des filtres. */
final class FilterNames {

    public const NATIVE_ALIASES = [
        'upper' => ['majuscule'], 'lower' => ['minuscule'], 'length' => ['longueur'],
        'default' => ['par_defaut'], 'escape' => ['echapper'],
        'replace' => ['remplacer'], 'capitalize' => ['capitaliser'],
        'truncate' => ['tronquer'], 'slug' => ['segment_url'],
        'first' => ['premier'], 'last' => ['dernier'], 'join' => ['joindre'],
        'url_encode' => ['encoder_url'], 'json_encode' => ['encoder_json'],
        'nl2br' => ['sauts_de_ligne'], 'markdown' => ['texte_markdown'], 'code' => ['extrait_code'],
    ];

    public static function Key(string $Name): string {

        return strtolower(str_replace('_', '', $Name));
    }

    /**
     * [EN] Validate the entire declaration before publishing any spelling.
     * [FR] Valide toute la déclaration avant d'en publier les noms.
     * @param list<string> $Names
     * @param array<string,list<string>> $Aliases
     * @return array<string,array{label:string,primary:string}>
     */
    public static function Index(array $Names, array $Aliases): array {

        if (!array_is_list($Names)) {
            throw new \InvalidArgumentException('Expected a list of filter names.');
        }
        $Index = [];
        $Declared = [];
        foreach ($Names as $Primary) {
            if (!is_string($Primary) || isset($Declared[$Primary]) || (array_key_exists($Primary, $Aliases)
                && (!is_array($Aliases[$Primary]) || !array_is_list($Aliases[$Primary])))) {
                throw new \InvalidArgumentException('Invalid filter or alias list.');
            }
            $Declared[$Primary] = true;
            foreach ([$Primary, ...($Aliases[$Primary] ?? [])] as $Name) {
                if (!is_string($Name) || !preg_match('/\A[a-z][a-z0-9]*\z/D', $Key = self::Key($Name))) {
                    throw new \InvalidArgumentException('Invalid filter identifier.');
                }
                if (isset($Index[$Key]) && $Index[$Key]['primary'] !== $Primary) {
                    throw new \InvalidArgumentException('Ambiguous filter name: ' . $Name);
                }
                $Index[$Key] ??= ['label' => $Name, 'primary' => $Primary];
            }
        }
        if (array_diff_key($Aliases, $Declared)) {
            throw new \InvalidArgumentException('Aliases require a declared filter.');
        }
        return $Index;
    }
}
