/**
 * OnePass AdminShell bridge (child side, protocol v1).
 *
 * When this app is embedded in the OnePass AdminShell canvas iframe:
 *  - sends `ready` to the parent (AdminShell origin only) and receives
 *    the sanitized `auth` claims ({ user: { name, email, role } })
 *  - reports its height (`resize`) via ResizeObserver so the shell can
 *    size the frame without nested scrollbars
 *  - can request in-shell navigation (`navigate`) for /admin/… paths
 * Messages are validated by exact origin + event.source === parent.
 * Standalone (top-level) visits are unaffected.
 */
(function () {
    'use strict';

    var meta = document.querySelector('meta[name="onepass-adminshell-origin"]');
    var ORIGIN = (meta && meta.content ? meta.content : 'https://onepass-gdbe.onrender.com').replace(/\/$/, '');
    var NAMESPACE = 'onepass-adminshell';
    var VERSION = 1;

    var embedded = window.parent !== window;
    var authUser = null;
    var authListeners = [];

    function post(type, payload) {
        if (!embedded) return;
        var message = { namespace: NAMESPACE, version: VERSION, type: type, payload: payload };
        // Mirror flat fields for parents that read them directly.
        Object.keys(payload).forEach(function (key) { message[key] = payload[key]; });
        window.parent.postMessage(message, ORIGIN);
    }

    function reportHeight() {
        if (!embedded) return;
        var height = Math.max(
            document.documentElement ? document.documentElement.scrollHeight : 0,
            document.body ? document.body.scrollHeight : 0
        );
        post('resize', { height: height });
    }

    function emitAuth(user) {
        authUser = user;
        authListeners.forEach(function (cb) { try { cb(user); } catch (e) { /* listener errors must not break the bridge */ } });
        document.dispatchEvent(new CustomEvent('onepass:admin-auth', { detail: user }));

        // Refresh any visible identity labels with the shell-provided claims.
        if (user && user.name) {
            document.querySelectorAll('.topbar-profile-name, .profile-name').forEach(function (el) {
                el.textContent = user.name;
            });
        }
    }

    window.addEventListener('message', function (event) {
        if (!embedded) return;
        if (event.origin !== ORIGIN || event.source !== window.parent) return;

        var data = event.data || {};
        if (data.namespace && data.namespace !== NAMESPACE) return;

        var payload = data.payload && typeof data.payload === 'object' ? data.payload : data;
        if (data.type === 'auth' && payload.user) {
            emitAuth(payload.user);
        }
    });

    if (embedded) {
        // The shell provides its own chrome; drop ours to avoid duplication.
        document.documentElement.classList.add('is-embedded');

        var sendReady = function () { post('ready', {}); };
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', sendReady);
        } else {
            sendReady();
        }
        window.addEventListener('load', function () { sendReady(); reportHeight(); });

        if (typeof ResizeObserver !== 'undefined' && document.body) {
            var raf = null;
            new ResizeObserver(function () {
                if (raf) cancelAnimationFrame(raf);
                raf = requestAnimationFrame(reportHeight);
            }).observe(document.body);
        }
        window.addEventListener('resize', reportHeight);
    }

    window.OnePassAdminShell = {
        embedded: embedded,
        ready: function () { post('ready', {}); },
        reportHeight: reportHeight,
        // Parent handles /admin/… paths in-shell; external URLs require its confirmation.
        navigate: function (url) { post('navigate', { url: String(url || '') }); },
        onAuth: function (cb) {
            if (typeof cb === 'function') {
                if (authUser) cb(authUser);
                authListeners.push(cb);
            }
        },
        get user() { return authUser; }
    };
})();
