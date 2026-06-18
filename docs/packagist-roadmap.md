# Feuille de route : publication v0.1.0 sur Packagist

## Contexte

Le projet `opal/opal-std` est pret pour une publication initiale sur Packagist. Le `composer.json`, la CI, les tests, Psalm et CS-Fixer sont en place. Il manque le pipeline de release automatise (tag, release notes, synchronisation Packagist).

## Etat actuel du projet

### Ce qui est pret

- `composer.json` complet (name, license, autoload, keywords, authors, support)
- CI GitHub Actions (check.yml : CS-Fixer + Psalm + PHPUnit)
- CHANGELOG.md au format Keep a Changelog avec entree v0.1.0
- LICENSE MIT
- phpunit.xml, psalm.xml, .php-cs-fixer.dist.php configures
- CONTRIBUTING.md

### Ce qui manque

1. **Workflow GitHub Actions de release** -- il n'existe pas de workflow pour creer automatiquement un tag, une release GitHub, et notifier Packagist
2. **Synchronisation Packagist** -- pas de webhook ni d'API token configure
3. **.gitignore** -- manque quelques patterns (IDE, .env)
4. **CHANGELOG.md** -- l'entree v0.1.0 mentionne encore `FileSystem` (ancien nom monolithique, maintenant `File`, `Directory`, `Link`)
5. **composer.json** -- pas de champ `minimum-stability` explicite (defaut `stable`, acceptable mais mieux d'etre explicite)

## Plan d'action

### Etape 1 : Corriger le CHANGELOG.md

L'entree v0.1.0 mentionne `FileSystem` qui a ete decompose en `File`, `Directory`, `Link`. Mettre a jour pour refleter l'architecture actuelle. Aussi ajouter `Fmt` qui n'est pas mentionne.

**Fichier** : `CHANGELOG.md`

### Etape 2 : Completer le .gitignore

Ajouter les patterns manquants :

```
.idea/
.vscode/
*.swp
*.swo
.env
.env.local
```

**Fichier** : `.gitignore`

### Etape 3 : Creer le workflow de release automatise

Creer `.github/workflows/release.yml` qui :

- Se declenche quand un tag `v*` est pousse
- Execute les checks (CS-Fixer, Psalm, PHPUnit) comme prerequis
- Cree une release GitHub avec notes generees automatiquement depuis le CHANGELOG
- Notifie Packagist via l'API

```yaml
name: Release

on:
  push:
    tags:
      - "v*"

permissions:
  contents: write

jobs:
  check:
    # Reprend le job de check.yml pour valider avant release
    uses: ./.github/workflows/check.yml

  release:
    name: Create GitHub Release
    needs: check
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v4

      - name: Extract version from tag
        id: version
        run: echo "version=${GITHUB_REF#refs/tags/v}" >> $GITHUB_OUTPUT

      - name: Extract changelog for this version
        id: changelog
        run: |
          # Extrait la section du CHANGELOG correspondant au tag
          sed -n "/^## \[${{ steps.version.outputs.version }}\]/,/^## \[/p" CHANGELOG.md | head -n -1 > release_notes.md

      - name: Create GitHub Release
        uses: softprops/action-gh-release@v2
        with:
          body_path: release_notes.md
          generate_release_notes: false
```

**Fichier** : `.github/workflows/release.yml`

### Etape 4 : Configurer Packagist (manuel, une seule fois)

1. Creer un compte sur https://packagist.org si pas deja fait
2. Soumettre le package via https://packagist.org/packages/submit en entrant l'URL du repo GitHub
3. Configurer le webhook GitHub pour la synchronisation automatique :
   - Sur Packagist : profil > Show API Token
   - Sur GitHub : Settings > Webhooks > Add webhook
   - Payload URL : `https://packagist.org/api/github?username=PACKAGIST_USERNAME`
   - Content type : `application/json`
   - Secret : le token API Packagist
   - Events : Just the push event

Une fois le webhook configure, Packagist detecte automatiquement les nouveaux tags et met a jour le package.

### Etape 5 : Publier la v0.1.0

Processus de release :

```bash
# 1. S'assurer que tout passe
make check

# 2. Mettre a jour le CHANGELOG (deplacer [Unreleased] -> [0.1.0])
# (deja fait dans ce cas)

# 3. Creer le tag et pousser
git tag -a v0.1.0 -m "v0.1.0 — Initial release"
git push origin v0.1.0

# 4. Le workflow release.yml cree automatiquement la release GitHub
# 5. Le webhook Packagist detecte le tag et publie le package
```

### Configuration optionnelle : release.yml pour auto-categoriser les PRs

Creer `.github/release.yml` pour personnaliser les notes de release generees par GitHub :

```yaml
changelog:
  categories:
    - title: Breaking Changes
      labels:
        - breaking
    - title: Features
      labels:
        - enhancement
    - title: Bug Fixes
      labels:
        - bug
    - title: Documentation
      labels:
        - documentation
    - title: Other Changes
      labels:
        - "*"
```

**Fichier** : `.github/release.yml`

## Verification

- [ ] CHANGELOG.md reflete l'architecture actuelle
- [ ] .gitignore couvre les patterns courants
- [ ] Le workflow release.yml se declenche sur un tag de test
- [ ] La release GitHub est creee avec les notes du CHANGELOG
- [ ] Le package apparait sur packagist.org/packages/opal/opal-std
- [ ] `composer require opal/opal-std` fonctionne depuis un projet tiers

## Sources

- [Packagist Best Practices](https://blog.phpfui.com/packagist-best-practices)
- [How to create and publish packages on Packagist](https://dev.to/xxzeroxx/how-to-create-and-publish-your-own-packages-on-packagist-2ho3)
- [GitHub — Automatically generated release notes](https://docs.github.com/en/repositories/releasing-projects-on-github/automatically-generated-release-notes)
- [softprops/action-gh-release](https://github.com/softprops/action-gh-release)
- [Packagist webhook setup](https://blog.programster.org/creating-a-github-webhook-for-packagist)
