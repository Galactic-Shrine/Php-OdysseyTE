# Filtres de collection d’Odyssey TE

| Filtre | Alias français | Exemple dans un template | Résultat pour la liste « Paris », « Tokyo » |
|---|---|---|---|
| `first` | `premier` | `{{ villes \| premier }}` | Paris |
| `last` | `dernier` | `{{ villes \| last }}` | Tokyo |
| `join` | `joindre` | `{{ villes \| joindre(" / ") }}` | Paris / Tokyo |

Les six noms sont réservés dans le registre natif. La casse ASCII et les underscores sont ignorés dans les noms de filtres. Par exemple, `Pre_mier` appelle `first`. Tout conflit avec le nom ou l’alias d’un filtre applicatif ou d’un plugin fait échouer son inscription entière. Les champs du contexte, dont `loop.first`, gardent leur sens.

## Sélection d’une valeur

`first` et `last` prennent une liste, un tableau associatif ou un objet `Traversable`. Ils sélectionnent une **valeur** suivant l’ordre de parcours, sans tri des clés. Sur un tableau, ils accèdent directement à la première ou à la dernière clé sans déplacer le pointeur interne.

Une collection vide ou une entrée `null` donne `null`. Ainsi, `{{ villes | premier | par_defaut("—") }}` affiche un tiret si la liste est vide. Les valeurs `0` et `false` conservent leur type. Une valeur composée peut alimenter un autre filtre, par exemple `{{ groupes | first | join(", ") }}`. Les règles habituelles d’affichage s’appliquent aux objets et tableaux.

Sur une chaîne UTF-8 ou un objet `Stringable`, le résultat est le premier ou le dernier graphème étendu, ou `null` pour le texte vide. Un objet à la fois itérable et convertible en texte est parcouru comme une collection. Le découpage utilise ICU avec `intl`, puis `\X` de PCRE si `intl` est absent. Les versions Unicode de ces bibliothèques peuvent différer. Un accent combiné reste attaché à sa lettre. Les autres entrées, dont les nombres isolés, déclenchent une `TemplateException`.

## Assemblage

`join(séparateur)` assemble les valeurs dans leur ordre d’arrivée en ignorant les clés, même répétées. Le séparateur est une chaîne littérale, vide par défaut. Il apparaît uniquement entre deux positions. Une collection vide ou `null` donne une chaîne vide.

Les chaînes, nombres et objets `Stringable` suivent la conversion en texte de PHP. La valeur `true` donne `1`. Les valeurs `false` et `null` occupent chacune une position vide. Avec les valeurs `0`, `null` et `2`, le filtre `join("/")` donne `0//2`.

Une chaîne seule en entrée, un séparateur d’un autre type, un tableau imbriqué ou un élément non convertible déclenchent une `TemplateException`. Le moteur vérifie l’UTF-8 du texte à découper, des éléments à assembler et du séparateur.

## Échappement et limites

Le résultat de `join` est du texte ordinaire. Une valeur `Markup` sélectionnée par `first` ou `last` redevient également du texte ordinaire. Le rendu HTML applique son échappement habituel à la sortie, séparateur compris.

Avec un itérateur, `first` s’arrête à la première valeur. Les filtres `last` et `join` consomment un générateur jusqu’à sa fin. Pour réutiliser les données, fournir un tableau ou un itérable réutilisable.

Chaque parcours d’itérateur et chaque assemblage sont bornés par `MaxLoopIterations` de l’environnement. Le dépassement lève une `TemplateException`. Ce plafond s’applique par appel, indépendamment du compteur des boucles `for`. Il ne concerne ni la sélection directe dans un tableau ni la segmentation d’une chaîne.
