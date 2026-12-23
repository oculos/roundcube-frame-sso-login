<?php

/**
 * Frame SSO login for Roundcube.
 *
 * For Roundcube embedded in another site's frame (e.g. Nextcloud with mail_roundcube)
 * and logging in with OAuth/OpenID Connect (oauth_login_redirect = true).
 *
 * When the session has ended, Roundcube redirects the frame to the identity provider.
 * If the provider still knows the user, it sends the frame straight back and nothing
 * shows. If the user must log in again, the provider's login page appears in the frame:
 * many embedding apps cannot handle a page from another origin there (mail_roundcube
 * shows "Unable to access the contents"), and providers often refuse to be framed.
 *
 * This plugin, only for requests loaded in a frame (Sec-Fetch-Dest: iframe):
 * 1. asks the provider for a silent login (prompt=none): when the provider's session
 *    is still valid, the user is logged in as before, without seeing anything;
 * 2. if the provider wants the user to log in, shows a page of Roundcube's own in the
 *    frame with a button that opens the provider's login in a new window; once the
 *    user is logged in there, the window closes and the frame loads the webmail.
 *
 * Requests not loaded in a frame (Roundcube opened directly in a tab) are not changed.
 *
 * @license AGPL-3.0-or-later
 */
class frame_sso_login extends rcube_plugin
{
    /** Errors of a silent login (prompt=none) that mean "the user must log in" */
    private const LOGIN_NEEDED = ['login_required', 'interaction_required', 'consent_required', 'account_selection_required'];

    /**
     * @return void
     */
    public function init()
    {
        $rcmail = rcmail::get_instance();

        if (empty($rcmail->oauth) || !$rcmail->oauth->is_enabled() || !$this->in_frame()) {
            return;
        }

        // 1. On the way to the provider: ask for a silent login. Done here, as Roundcube's
        // own OAuth handler (registered before plugins) may redirect in its startup hook.
        // The parameter is only used when Roundcube redirects to the provider.
        if (empty($rcmail->user->ID)) {
            $this->ask_silent_login($rcmail->oauth);
        }

        $this->add_hook('startup', [$this, 'startup']);
    }

    /**
     * Before Roundcube decides to redirect to the identity provider.
     *
     * @param array $args Hook arguments.
     *
     * @return array
     */
    public function startup($args)
    {
        $rcmail = rcmail::get_instance();

        if (!empty($rcmail->user->ID) || $rcmail->output->type !== 'html') {
            return $args;
        }

        // 2. The silent login was refused: the user has to log in. (Roundcube's handler
        // has already turned the error into a notice; show our page instead.)
        $callback = rcmail_output::path_info() === 'login/oauth'
            || rcube_utils::get_input_string('_action', rcube_utils::INPUT_GET) === 'oauth';
        $error = (string) rcube_utils::get_input_string('error', rcube_utils::INPUT_GET);

        if ($callback && in_array($error, self::LOGIN_NEEDED, true)) {
            $this->sign_in_page();
        }

        return $args;
    }

    /**
     * Whether the browser loads this page in a frame.
     *
     * @return bool
     */
    private function in_frame(): bool
    {
        return strtolower((string) rcube_utils::request_header('Sec-Fetch-Dest')) === 'iframe';
    }

    /**
     * Add prompt=none to the parameters Roundcube sends to the provider, for this request.
     *
     * Roundcube reads its OAuth options before plugins are loaded and offers no hook to
     * change them, so set them on its OAuth manager. If that ever fails, Roundcube simply
     * redirects as it does without this plugin.
     *
     * @param rcmail_oauth $oauth Roundcube's OAuth manager.
     *
     * @return void
     */
    private function ask_silent_login($oauth): void
    {
        try {
            $property = new ReflectionProperty($oauth, 'options');
            if (PHP_VERSION_ID < 80100) {
                $property->setAccessible(true);
            }
            $options = $property->getValue($oauth);
            if (!is_array($options)) {
                return;
            }
            $options['auth_parameters'] = ['prompt' => 'none'] + (array) ($options['auth_parameters'] ?? []);
            $property->setValue($oauth, $options);
        } catch (ReflectionException $e) {
            // Roundcube changed: keep its own behaviour
        }
    }

    /**
     * Show the page with the button that opens the provider's login in a new window,
     * and end the request.
     *
     * @return void
     */
    private function sign_in_page(): void
    {
        $rcmail = rcmail::get_instance();
        $this->add_texts('localization/');

        $provider = (string) $rcmail->config->get('oauth_provider_name', 'OAuth');
        $login = $rcmail->url(['_task' => 'login', '_action' => 'oauth'], false, true);
        $target = $rcmail->url(['_task' => 'mail'], false, true);
        $lang = str_replace('_', '-', (string) $rcmail->get_user_language());

        $q = function ($label, $vars = []) {
            return rcube::Q($this->gettext(['name' => $label, 'vars' => $vars]));
        };

        $html = '<!DOCTYPE html>
<html lang="' . rcube::Q($lang) . '">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>' . $q('title') . '</title>
<style>
:root { color-scheme: light dark; }
html, body { height: 100%; margin: 0; }
body {
    display: flex; align-items: center; justify-content: center;
    font-family: Roboto, -apple-system, "Segoe UI", Helvetica, Arial, sans-serif;
    background: #f4f4f4; color: #2c363a;
}
.box {
    max-width: 26rem; margin: 1rem; padding: 2rem 2.25rem; text-align: center;
    background: #fff; border-radius: 8px; box-shadow: 0 2px 12px rgba(0, 0, 0, .08);
}
h1 { margin: 0 0 .75rem; font-size: 1.35rem; }
p { margin: 0 0 1.25rem; line-height: 1.5; color: #5a6468; }
button {
    padding: .7rem 1.4rem; border: 0; border-radius: 4px; cursor: pointer;
    background: #37beff; color: #fff; font-size: 1rem; font-weight: 600;
}
button:hover { background: #1fb5ff; }
button[disabled] { opacity: .6; cursor: default; }
.hint { margin: 1.25rem 0 0; font-size: .85rem; }
.hint a { color: inherit; }
#waiting { display: none; }
@media (prefers-color-scheme: dark) {
    body { background: #161b1d; color: #c5d1d3; }
    .box { background: #21292c; box-shadow: none; }
    p { color: #9aa7aa; }
}
</style>
</head>
<body>
<div class="box">
<h1>' . $q('title') . '</h1>
<p>' . $q('text') . '</p>
<button type="button" id="signin">' . $q('button', ['provider' => $provider]) . '</button>
<p class="hint" id="waiting">' . $q('waiting') . '</p>
<p class="hint">' . $q('hint') . ' <a href="' . rcube::Q($target) . '" target="_blank" rel="noopener">' . $q('newtab') . '</a></p>
</div>
<script>
(function () {
    var login = ' . json_encode($login) . ',
        target = ' . json_encode($target) . ',
        button = document.getElementById("signin"),
        waiting = document.getElementById("waiting"),
        popup = null, timer = null;

    // Logged in when the window shows Roundcube again, outside its login task
    function done() {
        try {
            if (popup.closed) {
                return true;
            }
            var rc = popup.rcmail;
            return popup.location.origin === location.origin && rc && rc.env && rc.env.task && rc.env.task !== "login";
        } catch (e) {
            // At the provider: another origin
            return false;
        }
    }

    button.addEventListener("click", function () {
        popup = window.open(login, "frame_sso_login", "width=520,height=720");
        if (!popup) {
            // Pop-up blocked: log in in this tab instead
            window.top.location.href = login;
            return;
        }
        button.disabled = true;
        waiting.style.display = "block";
        clearInterval(timer);
        timer = setInterval(function () {
            if (!done()) {
                return;
            }
            clearInterval(timer);
            try {
                if (!popup.closed) {
                    popup.close();
                }
            } catch (e) {}
            location.replace(target);
        }, 700);
    });
})();
</script>
</body>
</html>';

        header('Content-Type: text/html; charset=' . RCUBE_CHARSET);
        header('Cache-Control: no-store');
        echo $html;
        exit;
    }
}
