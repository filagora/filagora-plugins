---
title: Turn on downloads and the JSON API
weight: 30
description: Switch on the optional download routes and JSON API, choose who may call them, and keep an audit trail of changes.
doc_type: how-to
---

You end up with plugin downloads and the JSON API served from your site, limited to the callers you choose, with a record of who changed what.

## Before you start

- `filagora/filagora-plugins` installed.
- For token access, an authentication package such as Laravel Sanctum.

## Steps

1. Turn the routes on. Both sets are off by default. Set them in `config/filagora-plugins.php` or with environment variables:

   ```bash
   FILAGORA_PLUGINS_DOWNLOADS_ENABLED=true
   FILAGORA_PLUGINS_API_ENABLED=true
   ```

   Downloads are served under `routes.downloads.prefix` (`plugins` by default) and the API under `routes.api.prefix` (`api/v1`).

2. Decide who may call the API. A browser session needs nothing more. A request with a token needs the matching ability on the token (`plugins:read`, `plugins:download` or `plugins:write`), and the capability key for the endpoint (`api.plugins.read` and so on) must be allowed by your access checker for the token's owner. Set a key to `null` to ask for none.

3. Tell the package which guard reads tokens. It never reads a token itself. By default it asks the guard in `routes.api.guard` for the user and the user's `tokenCan()`, so for Sanctum set the guard to `sanctum`. For anything else, bind your own `ApiUsers`.

4. Set the rate limits if the defaults do not suit you. `routes.api.throttle` sets requests a minute for reads, update checks and changes (120, 60 and 30), and `0` means no limit. Behind a proxy or CDN such as Cloudflare, make sure the host trusts its proxies, or every guest shares the proxy's address and one limit.

5. Keep an audit trail. Every call that changes something and goes through fires `ApiChangeMade` once, and never for a refused call:

   ```php
   use Filagora\Plugins\Events\ApiChangeMade;
   use Illuminate\Support\Facades\Event;
   use Illuminate\Support\Facades\Log;

   Event::listen(ApiChangeMade::class, function (ApiChangeMade $event) {
       Log::info('plugins api change', ['token' => $event->tokenId]);
   });
   ```

   The event carries what changed, the person, the plugin and version, the caller's address and the token's id, or `null` for a browser session. The package stores nothing itself.

6. Publish the contract if you want to. `Filagora\Plugins\Api\OpenApiSpec::path()` returns the location of an OpenAPI 3.1 description of every route, which you can serve as a documentation page or feed to a client generator.

## Check it worked

Request `GET /api/v1/plugin-types` from a browser session or with a token that can read. Download a plugin from `/plugins/{slug}/download`. Make a change through the API and see your listener run.

## Related

- [The plugins JSON API](/docs/concepts/json-api/)
- [Accept plugin uploads](/docs/packages/plugins/accept-plugin-uploads/)
- [Plugins package reference](/docs/packages/plugins/)
