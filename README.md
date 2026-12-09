# CWA extensions

Extensions for the [CWA template](https://github.com/components-web-app/components-web-app). An extension adds a
feature to a site as packages: a Symfony bundle for the API, a Nuxt module for the app, or both. Unlike a
[theme](https://github.com/components-web-app/themes), it copies no code into the project, so it updates like any
other dependency.

| Extension | | Composer | npm |
|---|---|---|---|
| `ecommerce` | A shop for digital goods: catalogue, basket, coupons, checkout, orders, downloads, receipts and sales reports | `components-web-app/ecommerce-bundle` | `@cwa/nuxt-ecommerce` |
| `ecommerce-opayo` | Opayo Pi payments for `ecommerce`: cards with 3-D Secure, PayPal, Apple Pay and Google Pay | `components-web-app/ecommerce-opayo-bundle` | `@cwa/nuxt-ecommerce-opayo` |

Both need `@cwa/nuxt` 2.0.0-alpha.44 and `components-web-app/api-components-bundle` 2.0.0-alpha.48 or later.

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
copy the files in the extension's `install/api/` to the same paths under `api/`.

Each package's README has the rest: `ecommerce/api`, `ecommerce/app`, `ecommerce-opayo/api` and `ecommerce-opayo/app`.

## An extension's folder

- `extension.json`:
  - `name` and `description`.
  - `needs`: the extensions it needs.
  - `module` and `bundle`: the oldest `@cwa/nuxt` and `api-components-bundle` it works with.
  - `composer` and `packages`: its Composer and npm packages, with their constraints.
  - `nuxtModules`: the npm packages to register as Nuxt modules. Each must be one of its own `packages`.
- `install/api/config/packages/` and `install/api/config/routes/`: the YAML settings `cwa add` copies into the project,
  for bundles with no Symfony Flex recipe. Nothing else can be installed.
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
```

`ecommerce-opayo/api` finds the e-commerce bundle through a Composer path repository to `../../ecommerce/api`, and
`ecommerce-opayo/app` uses the workspace's `@cwa/nuxt-ecommerce`. Released, they use the published versions.

## Releases

Every package in the repository shares one version. To release:

1. Set the version in each `app/package.json`, and add it to each CHANGELOG with the date.
2. Tag the commit `v<version>`, such as `v0.1.0-alpha.1`, and push the tag.

The release workflow then publishes each `app/` package to npm with provenance, and splits each `api/` folder into its
read-only repository, `components-web-app/ecommerce-bundle` and `components-web-app/ecommerce-opayo-bundle`, with
the same tag, which Packagist picks up. It needs the `NPM_TOKEN` and `SPLIT_ACCESS_TOKEN` secrets.

## Licence

MIT
