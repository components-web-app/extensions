# CWA extensions

Extensions for the [CWA template](https://github.com/components-web-app/components-web-app). An extension adds a
feature to a site as packages: a Symfony bundle for the API, a Nuxt module for the app, or both. Unlike a
[theme](https://github.com/components-web-app/themes), it copies no code into the project, so it updates like any
other dependency.

| Extension | | Composer | npm |
|---|---|---|---|
| `ecommerce` | A shop for digital goods: catalogue, basket, coupons, checkout, orders, downloads, receipts and sales reports | `components-web-app/ecommerce-bundle` | `@cwa/nuxt-ecommerce` |
| `ecommerce-opayo` | Opayo Pi payments for `ecommerce`: cards with 3-D Secure, PayPal, Apple Pay and Google Pay | `components-web-app/ecommerce-opayo-bundle` | `@cwa/nuxt-ecommerce-opayo` |

Both need `@cwa/nuxt` 2.0.0-beta.3 and `components-web-app/api-components-bundle` 2.0.0-beta.6 or later; 0.1.0-alpha.10 needs 2.0.0-beta.2 or later of both, with the bundle below 2.0.0-beta.4; 0.1.0-alpha.9 needs 2.0.0-beta.1 or later of both, 0.1.0-alpha.5 to 0.1.0-alpha.8 need `@cwa/nuxt` 2.0.0-alpha.66 and the bundle alpha.74 or later, 0.1.0-alpha.4 needs alpha.70 or later, and 0.1.0-alpha.3 and earlier need 2.0.0-alpha.48 up to alpha.69.

## Add one

In a CWA project with its stack running (`sh bin/up`):

```sh
npx -p create-cwa cwa add ecommerce
npx -p create-cwa cwa add ecommerce-opayo
npx -p create-cwa cwa remove ecommerce-opayo
```

`cwa add` installs the extension's Composer and npm packages, writes its settings to `api/config/`, adds its Nuxt
module to `app/extensions.json` and creates the migration. Commit it all with `cwa.<name>.lock.json`. An extension that
needs another asks you to add that first, and `cwa remove` refuses to remove one that something else needs. Updates
come with `composer update` and `pnpm up`.

Without `cwa`, install the packages yourself (`composer require`, `pnpm add`), list the Nuxt module in `modules`, and
copy the files in the extension's `install/api/` to the same paths under `api/`. For `ecommerce` that includes
`src/Entity/ProductPageData.php`, the shop's product page data; rename it or add fields as the site needs, and keep
`product_class` naming it.

Each package's README has the rest: `ecommerce/api`, `ecommerce/app`, `ecommerce-opayo/api` and `ecommerce-opayo/app`.

## Try one before it is released

To use this repository's packages in a project before they are on Packagist and npm, copy them into it. Composer runs
in the `php` container, which mounts only `api/`, and pnpm in the `app` container, which mounts only `app/`, so a
path outside them, or a symlink to one, does not resolve. No `cwa` flag is needed.

1. Copy the four packages into the project. Run it again after each change here:
   ```sh
   bin/dev-copy ../my-site
   ```
   It builds the Nuxt modules first, then writes `api/extensions-dev/ecommerce`, `api/extensions-dev/ecommerce-opayo`, `app/extensions-dev/nuxt-ecommerce`
   and `app/extensions-dev/nuxt-ecommerce-opayo`, without `vendor/`, `node_modules/` or build output.
2. Keep the copies out of git, in the project's `.gitignore`:
   ```gitignore
   /api/extensions-dev/
   /app/extensions-dev/
   ```
3. In `api/composer.json`, add a path repository for each bundle. `symlink: false` copies it into `vendor/`, and
   `versions` gives it the version `extension.json` asks for:
   ```json
   "repositories": [
       { "type": "path", "url": "extensions-dev/ecommerce", "options": { "symlink": false, "versions": { "components-web-app/ecommerce-bundle": "0.1.0-alpha.11" } } },
       { "type": "path", "url": "extensions-dev/ecommerce-opayo", "options": { "symlink": false, "versions": { "components-web-app/ecommerce-opayo-bundle": "0.1.0-alpha.11" } } }
   ]
   ```
4. In `app/package.json`, add the Nuxt modules to `dependencies` with `file:`, then install them:
   ```json
   "@cwa/nuxt-ecommerce": "file:./extensions-dev/nuxt-ecommerce",
   "@cwa/nuxt-ecommerce-opayo": "file:./extensions-dev/nuxt-ecommerce-opayo"
   ```
   ```sh
   docker compose exec app pnpm install
   ```
   Use `file:`, not `link:`: pnpm installs a `link:` package's own dependencies nowhere, so the module's imports, such
   as `@unovis/ts`, do not resolve.
5. Add the extension from this folder:
   ```sh
   npx -p create-cwa cwa add ../extensions/ecommerce
   npx -p create-cwa cwa add ../extensions/ecommerce-opayo
   ```
   `cwa add` requires each bundle through the path repository, and leaves the npm packages alone because
   `app/package.json` already lists them. It copies `install/api/`, writes `app/extensions.json` and the lock, and makes
   the migration as usual.

After another `bin/dev-copy`, run `docker compose exec php composer update components-web-app/ecommerce-bundle
components-web-app/ecommerce-opayo-bundle` and `docker compose exec app pnpm install`, then restart the app container.
Once the packages are released, remove the two path repositories and replace the `file:` entries with the released
versions before committing `api/composer.json`, `api/composer.lock`, `app/package.json` or `app/pnpm-lock.yaml`.

## An extension's folder

- `extension.json`:
  - `name` and `description`.
  - `needs`: the extensions it needs.
  - `module` and `bundle`: the oldest `@cwa/nuxt` and `api-components-bundle` it works with.
  - `composer` and `packages`: its Composer and npm packages, with their constraints.
  - `nuxtModules`: the npm packages to register as Nuxt modules. Each must be one of its own `packages`.
- `install/api/`: the files `cwa add` copies into the project's `api/`, which the site then owns: YAML settings in
  `config/packages/` and `config/routes/`, for bundles with no Symfony Flex recipe, and classes the bundle needs in
  `src/`, `templates/` and `config/serializer/`, such as `ecommerce`'s `src/Entity/ProductPageData.php`, the product
  page data class `product_class` names. Nothing else can be installed.
- `api/`: the Symfony bundle, a Composer package of its own.
- `app/`: the Nuxt module, an npm package of its own.

## Rules

- **Names.** An extension's name is lower-case letters, digits and hyphens, and never the name of a
  [theme](https://github.com/components-web-app/themes): `cwa add <name>` looks in both repositories. A provider for
  another extension is named after it, such as `ecommerce-opayo`. Bundles are `components-web-app/<name>-bundle` with
  the namespace `Silverback\<Name>Bundle`, and Nuxt modules are `@cwa/nuxt-<name>`.
- **Its own repository, in effect.** A package never imports from the site (`App\`, the app's own files). Each has its
  own `composer.json` or `package.json`, README, CHANGELOG, MIT licence and tests, which run on their own. An extension
  that builds on another uses only its public contracts: its interfaces, service tags, config, events and Nuxt hooks.
- **No secrets in config.** A provider's keys and secrets are never read from committed config. They come from
  environment variables (`CWA_API_*`, `NUXT_*`, or a bundle's own such as `ECOMMERCE_SECRETS_KEY`), or from the
  e-commerce bundle's payment methods, which seal them with that key. The `install/` settings hold only placeholders.
- **API paths under `/_api`.** Every route an extension adds sits under the API's `/_api` prefix, as API Platform
  resources or imported routes (the e-commerce routes under `/_api/_ecommerce`).
- **Private responses.** A response that depends on the visitor (a basket, orders, an account) sends `Cache-Control`
  with `private` (the e-commerce bundle sends `private, no-store`), never `no-store` alone, which a shared cache may
  still serve to someone else.

## Develop

```sh
# API: each bundle on its own, PHP 8.5
cd ecommerce/api && composer install && vendor/bin/phpunit
cd ecommerce-opayo/api && composer install && vendor/bin/phpunit

# App: one pnpm workspace for every */app
pnpm install
pnpm test
pnpm build
bin/check-fresh-app
```

`ecommerce-opayo/api` finds the e-commerce bundle through a Composer path repository to `../../ecommerce/api`, and
`ecommerce-opayo/app` uses the workspace's `@cwa/nuxt-ecommerce`. Released, they use the published versions.

The Nuxt modules publish a build, `dist/`, made with `@nuxt/module-builder`: Nitro does not transpile TypeScript in
`node_modules`. `pnpm build` runs `nuxt-module-build prepare`, which loads each module in a Nuxt app with `@cwa/nuxt`
(its `nuxt.config.ts`) so the runtime's declarations are typed against `.nuxt/tsconfig.json`, then
`nuxt-module-build build`. `pnpm pack` builds through `prepack`. `@cwa/nuxt-ecommerce-opayo` loads the built
`@cwa/nuxt-ecommerce`, so build the workspace before packing it on its own. The tests need no build: they run on the
source, and `ecommerce-opayo/app`'s vitest config points `@cwa/nuxt-ecommerce/runtime` at
`ecommerce/app/src/runtime`.

`bin/check-fresh-app` packs both modules, installs the tarballs into a new Nuxt app with `@cwa/nuxt`
(`test/fresh-app`), builds it, starts the built server and checks the module's `/basket` page renders and its server
route answers. CI runs it too.

## Releases

Every package in the repository shares one version, and no release secret is stored anywhere. To release:

1. Set the version in each `app/package.json`, and replace `(unreleased)` with the date in each CHANGELOG heading,
   such as `## 0.1.0-alpha.1 (2026-12-10)`.
2. Tag the commit `v<version>`, such as `v0.1.0-alpha.1`, and push the tag.
3. Run `bin/split <tag>`. With your own git credentials, it splits each `api/` folder at the tag with
   `git subtree split` and pushes it to `main`, with the tag, in its read-only repository,
   `components-web-app/ecommerce-bundle` and `components-web-app/ecommerce-opayo-bundle`. It refuses a tag that does
   not exist or whose version is not a dated heading in each bundle's CHANGELOG, skips a repository that already has
   the tag, and pushes nowhere else, so it is safe to run again.
4. The tag's release workflow checks each `app/package.json` has the tag's version, builds the workspace, packs it
   with pnpm (which builds `dist/` again through `prepack` and turns `workspace:*` into the version) and **stages** it
   on npm through trusted publishing, with provenance, as `@cwa/nuxt` does. A maintainer then approves it with 2FA on
   npmjs.com › Staged Packages, or with `npm stage approve <id>`; nothing goes live before that. The dist-tag follows
   `@cwa/nuxt`: a pre-release is `latest` while no stable version is on npm, then its own tag (`alpha`, `beta`, `rc`).
   A version already on npm is skipped.

Once, for each new npm package: a trusted publisher can only be set on a package that exists, so publish its first
version by hand (`pnpm pack`, then `npm publish <tarball> --access public` with your 2FA code). Then, on npmjs.com,
open the package's Settings › Trusted publisher, choose GitHub Actions, enter `components-web-app/extensions` and
`release.yml`, and allow staged publishing only.

Once, for each bundle: submit its split repository on Packagist. Its GitHub hook then updates Packagist on each push.

## Licence

MIT
