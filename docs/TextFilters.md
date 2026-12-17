# Filtres de texte d’Odyssey TE

Ces filtres sont disponibles dans chaque environnement Odyssey. Ils acceptent du texte UTF-8, un objet `Stringable` ou `null`, qui devient une chaîne vide. Ils renvoient toujours du texte ordinaire. Le moteur applique donc son échappement HTML habituel, même si la valeur initiale était un objet `Markup`.

| Filtre | Alias français | Exemple dans un template |
|---|---|---|
| `replace` | `remplacer` | `{{ titre \| replace("_", " ") }}` |
| `capitalize` | `capitaliser` | `{{ titre \| capitaliser }}` |
| `truncate` | `tronquer` | `{{ extrait \| truncate(120) }}` |
| `slug` | `segment_url` | `{{ titre \| SegmentUrl }}` |

La casse ASCII et les underscores sont ignorés dans les noms de filtres. Un filtre applicatif ou un plugin qui déclare un nom déjà réservé, y compris un alias, provoque le rejet de toute son inscription. Ces règles laissent les variables et leur contenu inchangés.

## Remplacement et capitalisation

`replace(recherche, remplacement)` remplace toutes les occurrences littérales en une passe, en respectant la casse. Une recherche vide laisse le texte intact. Les caractères spéciaux des expressions régulières restent littéraux. Deux écritures Unicode canoniquement équivalentes doivent avoir la même représentation pour correspondre.

`capitalize` passe le texte en minuscules puis met son premier caractère en capitale. Les espaces initiaux restent en place. Par exemple, `éCOLE DE PARIS` devient `École de paris` avec la prise en charge Unicode. La conversion utilise en priorité `mbstring`, puis ICU si `intl` est disponible. Sans ces deux extensions, seuls les caractères ASCII changent de casse.

## Longueur de l’extrait

`truncate(limite, suffixe)` utilise par défaut 120 graphèmes et le suffixe `…`. Le suffixe compte dans la limite. Un texte de 120 graphèmes reste intact. Avec 121 graphèmes, le résultat contient les 119 premiers et `…`.

- Un suffixe vide permet de garder les 120 premiers graphèmes.
- Si le suffixe seul atteint ou dépasse la limite, le résultat contient uniquement le début du suffixe, dans cette limite.
- Une limite de zéro produit une chaîne vide. Une limite négative ou un texte UTF-8 invalide déclenche une exception de template.

Le calcul porte sur les graphèmes étendus du texte avant échappement HTML. Il ne mesure ni les pixels ni la largeur des colonnes à l’écran. ICU assure la segmentation avec `intl`. Sans cette extension, le moteur utilise `\X` de PCRE. Les deux méthodes conservent les accents combinés, les drapeaux et les séquences d’emojis testées. La segmentation de certaines ligatures indiciennes peut varier selon les versions d’Unicode prises en charge. Le filtre historique `length` conserve sa propre méthode de comptage.

## Segment d’URL

`slug` met en minuscules les mots constitués de lettres ou de chiffres Unicode et conserve les marques qui leur sont rattachées. Il relie les mots par un tiret simple. Une entrée sans mot donne une chaîne vide.

Avec `intl`, la transformation ICU `Latin-ASCII` simplifie les caractères latins. Ainsi, `Été à 東京` devient `ete-a-東京`. Avec seulement `mbstring`, le résultat est `été-à-東京`. Sans les deux extensions, il devient `Été-à-東京`.

L’application reste responsable de l’unicité, de la stabilité des URL persistées et de l’encodage du segment dans une URL. Les sorties peuvent varier entre environnements dont les extensions diffèrent.
