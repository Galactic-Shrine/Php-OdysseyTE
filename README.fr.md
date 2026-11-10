# Galactic-Shrine Odyssey TE — 0.1.0-alpha.2

**Odyssey Template Engine** est un moteur de templates PHP 8.4+ autonome, inspiré de l'ergonomie de Twig, mais **sans dépendance à `twig/twig`, `symfony/*` ni `ender/*`**. Il fournit son propre lexer, parser, compilateur d'instructions et interpréteur.

Syntaxe initiale : variables `{{ title }}`, conditions `{% if %}` / `{% else %}` / `{% endif %}`, boucles `{% for %}`, inclusions `{% include %}`, filtres et déclarations `{% plugins ["slug"] %}`. Les plugins doivent être préalablement enregistrés et activés par l'application : la déclaration n'installe ni n'exécute de package distant.

La sortie HTML est échappée par défaut. Le compilateur n'utilise pas `eval()` ; le chargeur filesystem limite les inclusions à sa racine. L'utilisation de filtres tiers reste du PHP de confiance et ne constitue pas une sandbox. L'alpha.2 ajoute l'heritage `extends`/`block`/`parent()`, les composants isoles et un cache disque JSON facultatif. Les macros, l'edition web des plugins et la compatibilite complete Twig ne sont pas encore prises en charge.

Pour utiliser Odyssey TE indépendamment d'Ender :

```php
$Env = new \GalacticShrine\Odyssey\Environment\Environment(
    new \GalacticShrine\Odyssey\Loader\FilesystemLoader(__DIR__ . '/templates')
);
echo $Env->Render('home.odyssey', ['title' => 'Bienvenue']);
```

Dans Ender, `ender/webapp` est la distribution qui l'installe par défaut. Pour le détail et les avertissements, voir `README.md` et, dans le workspace, `docs/WEBAPP-ODYSSEY.md`.
