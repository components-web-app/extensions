# Security policy

## Supported versions

Until 0.1.0 is released, only the latest `0.1.0` prerelease of each extension gets security fixes:

- `@cwa/nuxt-ecommerce` and `components-web-app/ecommerce-bundle`
- `@cwa/nuxt-ecommerce-opayo` and `components-web-app/ecommerce-opayo-bundle`

Older alphas are not patched: upgrade to the latest release, with the `@cwa/nuxt` and `api-components-bundle` versions
the [README](README.md) names.

Vulnerabilities in the Nuxt module, the API bundle or the template can be reported the same way, on
[cwa-nuxt-module](https://github.com/components-web-app/cwa-nuxt-module),
[api-components-bundle](https://github.com/components-web-app/api-components-bundle) or
[components-web-app](https://github.com/components-web-app/components-web-app).

## Reporting a vulnerability

Please don't open a public issue, pull request or discussion for a security problem. Report it privately:

- on GitHub: **Security** tab → **Report a vulnerability** (private vulnerability reporting), or
- by email to **hello@cwa.rocks**.

Include:

- the extension versions, and the `@cwa/nuxt` and `api-components-bundle` versions,
- the payment provider, if one is involved,
- what is affected and how it could be exploited,
- steps to reproduce, or a proof of concept,
- any fix or mitigation you have in mind.

Never send real card details, customer data or live payment provider keys in a report.

## What to expect

We aim to acknowledge a report within 3 working days, keep you updated while we look into it, and credit you when a fix
is released, unless you'd rather stay anonymous.

## Fixing vulnerabilities

The same time frames apply to a vulnerability reported to us and to a published advisory for one of our dependencies,
counted from when we confirm it affects an extension:

| Severity (CVSS) | Fix released within |
|---|---|
| Critical | 7 days |
| High | 30 days |
| Medium | 90 days |
| Low | the next planned release |

Dependabot checks the npm, Composer and GitHub Actions dependencies every week. CI runs `pnpm audit` and
`composer audit` on every push and pull request and fails on any published advisory, and scans the code with Semgrep.
Advisories in build or test tooling that have a fixed release are cleared with an override in `pnpm-workspace.yaml`.

These are our aims, not a guarantee: this is a small open-source project with no bug bounty, and the software is
provided "as is", without warranty, under the [MIT licence](LICENSE).
