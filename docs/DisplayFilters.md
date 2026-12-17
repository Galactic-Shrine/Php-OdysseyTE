# Encodage et affichage dans Odyssey TE

| Filtre | Alias français | Usage |
|---|---|---|
| `url_encode` | `encoder_url` | `{{ segment \| url_encode }}` |
| `json_encode` | `encoder_json` | `{{ donnees \| json_encode }}` |
| `nl2br` | `sauts_de_ligne` | `{{ message \| nl2br }}` |
| `markdown` | `texte_markdown` | `{{ description \| markdown }}` |
| `code` | `extrait_code` | `{{ extrait \| code("php") }}` |

Les cinq filtres et leurs alias sont natifs. La casse ASCII et les underscores ne distinguent pas deux noms. Une déclaration applicative ou un plugin qui réserve déjà un de ces noms doit choisir un nom distinct avant intégration. Le moteur refuse la collision sans écraser un filtre.

## Encodage

`url_encode` encode les octets d’un seul composant selon RFC 3986. L’espace devient `%20`, la barre oblique `%2F`. Il accepte les scalaires, le texte `Markup` et `null` (chaîne vide). Le template conserve la responsabilité du chemin et du schéma de l’URL. Par exemple, `<a href="/recherche?q={{ terme | url_encode }}">` garde la destination fixe.

`json_encode` renvoie une chaîne JSON compacte pour les tableaux, les scalaires et `null`. Il conserve Unicode et la partie décimale de `3.0`. Dans les chaînes JSON, les chevrons, les guillemets, les apostrophes et les esperluettes sont encodés en séquences Unicode. L’échappement HTML habituel reste appliqué au résultat, y compris aux guillemets structurels. Dans `<div data-items="{{ items | json_encode }}">`, la valeur lue via `dataset.items` est donc du JSON. Ce filtre ne fournit pas un document JSON autonome ni une interpolation dans un script.

Les objets, ressources, cycles, valeurs non finies et chaînes JSON d’entrée non UTF-8 provoquent une `TemplateException`. Aucun sérialiseur d’objet n’est appelé. La profondeur est limitée à 64 niveaux de tableaux. Le nombre cumulé de leurs éléments est limité par `MaxLoopIterations` pour chaque appel.

## Affichage dans le corps HTML

Ces trois filtres acceptent du texte, les scalaires et `null`. Ils échappent aussi les entrées `Markup` et préservent les entités littérales. Les octets UTF-8 invalides sont remplacés par U+FFFD.

* `nl2br` insère `<br>` avant chaque retour à la ligne et conserve ses caractères d’origine.
* `code` place le texte échappé dans `<pre><code>`. Le langage facultatif ajoute uniquement une classe CSS `language-…`. Le nom doit commencer par une lettre ASCII ou un chiffre et compter au plus 32 caractères. Les caractères supplémentaires autorisés sont `_`, `+`, `#`, `.` et `-`. Un nom invalide déclenche une `TemplateException`. Le filtre ne compile rien, n’interprète aucune directive, ne charge aucun fichier et n’ajoute aucun script de coloration.
* `markdown` reconnaît les paragraphes séparés par des lignes vides, les titres de 1 à 6 dièses, les listes simples à puces (`-`, `+`, `*`), le gras et l’italique par astérisques, le code en ligne par accents graves et les blocs délimités par trois accents graves. Un bloc ouvert s’étend jusqu’à la fermeture ou à la fin du texte. Le sous-ensemble est volontairement limité, sans dépendance CommonMark, imbrication de styles, liens actifs, chargement d’images ou HTML libre.

Fournir le contenu non fiable **comme donnée du contexte**. Ne jamais le concaténer au source du template. Placer le filtre de présentation en dernier. Une conversion ultérieure en chaîne retrouve le texte d’origine, sans les balises produites. Le moteur n’émet pas de fragment dans une balise, un commentaire ou une zone de texte brut détectée par son suivi du contexte HTML. Ce suivi suppose un template HTML de confiance et correctement formé. Ne pas interpoler de données dans du JavaScript, du CSS ou des attributs non délimités.

## Suite prévue pour la 1.0

Deux lots distincts restent à réaliser. Le premier permettra aux plugins de fournir des fonctions de template, dont `today()`. Le second, Date & Time, conservera `duration` et ajoutera `age` et le nom du fuseau horaire. Aucun de ces ajouts ne fait partie des cinq filtres ci-dessus.
