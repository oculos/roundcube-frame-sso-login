# Frame SSO login for Roundcube

For Roundcube embedded in a frame of another site, such as Nextcloud with the RoundCube app (mail_roundcube), that logs users in with OAuth / OpenID Connect (`oauth_login_redirect = true`, e.g. with Keycloak).

## The problem

When the Roundcube session ends, Roundcube sends the frame to the identity provider. If the provider still knows the user, it sends the frame straight back and nothing shows. If the user has to log in again, the provider's login page would appear in the frame, but many embedding apps cannot show a page from another address there. mail_roundcube shows *"Unable to access the contents of the wrapped RoundCube instance"*. Providers often refuse to be framed as well.

## What the plugin does

Only for requests that the browser loads in a frame (`Sec-Fetch-Dest: iframe`):

1. It asks the provider for a **silent login** (`prompt=none`). If the provider's session is still valid, the user is logged in as before, without seeing anything.
2. If the provider wants the user to log in, the plugin shows a page of Roundcube's own in the frame: *"Your webmail session has ended"*, with a button that opens the provider's login **in a new window**. Once the user has logged in there, the window closes and the frame loads the webmail.

Roundcube opened directly in a browser tab is not affected: those requests are not loaded in a frame, and the plugin does nothing.

## Requirements

- Roundcube 1.6 or later with OAuth configured (`oauth_*` options), tested with 1.7
- A provider that supports `prompt=none` (OpenID Connect; Keycloak does)
- A browser that sends `Sec-Fetch-Dest` (all current browsers)

## Installation

Copy the plugin to `plugins/frame_sso_login` and add `frame_sso_login` to `$config['plugins']`. There is nothing to configure.

## How it works

Roundcube reads its OAuth options before plugins are loaded and has no hook to change the authorization parameters, so the plugin adds `prompt=none` to the options of Roundcube's OAuth manager for framed requests. If a future Roundcube version changes this, the plugin does nothing, and Roundcube redirects as it would without it.

## License

AGPL-3.0-or-later. See [LICENSE](LICENSE).
