# Contributing to PortalCove

PortalCove is in development. There is no published installable release or supported release branch yet.

## Discussing a change

Search [existing issues](https://github.com/eduardosrios/plugindev31/issues) before filing a report. Describe the customer problem, expected behavior and a concise reproduction. For a substantial proposal, discuss the intended behavior before investing in a large patch.

Keep security-sensitive findings private using [SECURITY.md](SECURITY.md).

## Preparing a contribution

Make a focused change that addresses one clear problem. Preserve existing behavior outside that problem and explain any deliberate behavior change.

Exercise the affected workflow in a disposable WordPress installation and report the WordPress/PHP versions, relevant roles, steps and results. Include useful checks that you actually ran; distinguish an untested assumption from an observed result. Remove credentials, customer information and private environment data from examples and screenshots.

Use readable code, established WordPress APIs and clear English source strings that remain translatable. Authorization, validation and safe output must follow the affected operation and object, including direct requests.

## Pull requests

Open a pull request against the repository's default branch. State the problem, resulting behavior, affected files and validation. Link the relevant issue when one exists. Explain new dependencies and any required third-party notices.

Keep generated packages and unrelated changes out of the patch. The maintainer may request a smaller scope, clarification or additional evidence before accepting it. A submitted pull request is not a promise of inclusion or a release date.

## Rights and licensing

Submit only work you have the right to contribute. Changes to GPL-covered PHP and integrated HTML must remain compatible with GPL-2.0-or-later. For a new asset or dependency, identify its author, source, license and the permission needed to distribute it with the product.

Follow the license applicable to the component you change. Do not assume that an asset is GPL-licensed because it appears in this public repository, and do not remove existing copyright or license notices.

Participation follows [CODE_OF_CONDUCT.md](CODE_OF_CONDUCT.md).
