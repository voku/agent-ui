# Development

This page moved here from the Development section of the top-level
[README](../README.md#development). See also [CONTRIBUTING](../CONTRIBUTING.md) and
[AGENTS.md](../AGENTS.md).

```bash
composer install
composer ci
```

`composer ci` runs Composer validation, PHPUnit, PHPStan at max level, template
syntax linting, and php-cs-fixer in check mode; CI runs it on PHP 8.3, 8.4 and
8.5.

The v0.6 and v0.10 merge gates were each proven on PHP 8.3/8.4/8.5 after their
owner prerequisites landed. Owner-package tests provide the destructive setup
safety proof against real temporary repositories; agent-ui separately proves it
does not bypass those owners or turn stale browser state into authority.

## Where to work in this repository

`agent-ui` presents owner truth; it must not reimplement it. These paths identify
where a UI change belongs:

| Concern | Source of truth |
| --- | --- |
| HTTP input, routing and security | [`src/Http/`](../src/Http/) and [`src/Security/`](../src/Security/) |
| Owner-backed integration/adapters | [`src/Integration/`](../src/Integration/) |
| Task views and application models | [`src/Feature/`](../src/Feature/), [`src/Application/`](../src/Application/) and [`src/View/`](../src/View/) |
| Server-rendered pages and styling | [`templates/`](../templates/) and [`templates/layout/app.css`](../templates/layout/app.css) |
| Local entry point and browser assets | [`public/`](../public/), [`bin/`](../bin/) and [`src/View/client.js`](../src/View/client.js) (loaded by [`ClientScript.php`](../src/View/ClientScript.php)) |
| Experimental local terminal transport | [`tools/terminal/local-cockpit.cjs`](../tools/terminal/local-cockpit.cjs) (session start/stop, not workflow authority) |
| Regression and security contracts | [`tests/`](../tests/) and [`composer.json`](../composer.json) |
