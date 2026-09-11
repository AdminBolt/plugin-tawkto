/*
 * The customer's chat page.
 *
 * A shell, on purpose. Everything that matters - which widget to load, who
 * the panel says is looking at it, whether their email address is signed -
 * is decided in the plugin and arrives in one answer. This puts the script
 * tawk.to gives you on the page, with that answer already applied, and says
 * something useful when it cannot.
 *
 * The frame is sandboxed out of the panel's origin, so nothing here can read
 * the panel around it, and the call below is authenticated by a token the
 * panel minted when it drew the page.
 */
(function () {
    'use strict';

    var EMBED_PREFIX = 'https://embed.tawk.to/';
    var GIVE_UP_AFTER = 12000;

    var chat = document.getElementById('chat');
    var notice = document.getElementById('state');

    /** Replace the status panel. Text only: nothing here builds markup. */
    function say(heading, lines, link) {
        var panel = document.createElement('div');
        panel.className = 'notice';

        var title = document.createElement('h1');
        title.textContent = heading;
        panel.appendChild(title);

        lines.forEach(function (line) {
            var paragraph = document.createElement('p');
            paragraph.textContent = line;
            panel.appendChild(paragraph);
        });

        if (link) {
            var wrapper = document.createElement('p');
            var anchor = document.createElement('a');
            anchor.href = link;
            anchor.textContent = 'Open the chat on tawk.to';
            anchor.target = '_blank';
            anchor.rel = 'noopener noreferrer';
            wrapper.appendChild(anchor);
            panel.appendChild(wrapper);
        }

        notice.replaceWith(panel);
        notice = panel;
    }

    function failed(state) {
        if (document.body.classList.contains('ready')) {
            return;
        }

        say(
            'The chat window could not load',
            [
                'Something between this panel and tawk.to is blocking the widget: a content policy on the panel, an extension in this browser, or tawk.to itself being unreachable.',
                'The same conversation works on tawk.to\'s own page.'
            ],
            state && state.direct_url
        );
    }

    function load(state) {
        // The plugin validated these before sending them. Checked again here
        // because this is the line that turns an answer into a script tag,
        // and it should be readable as safe on its own.
        if (typeof state.embed !== 'string' || state.embed.lastIndexOf(EMBED_PREFIX, 0) !== 0) {
            say('Live chat is not available', ['This panel is not configured with a tawk.to widget.']);

            return;
        }

        window.Tawk_API = window.Tawk_API || {};
        window.Tawk_LoadStart = new Date();

        // Set before the script arrives: tawk.to reads the visitor once, as
        // it starts. The hash is what makes the address worth anything to the
        // agent, and it was computed in the plugin under a key that never
        // leaves it.
        if (state.visitor && Object.keys(state.visitor).length > 0) {
            window.Tawk_API.visitor = state.visitor;
        }

        if (state.display === 'inline') {
            var container = document.createElement('div');
            container.id = 'tawk_' + state.property_id;
            chat.classList.add('inline');
            chat.appendChild(container);
            window.Tawk_API.embedded = container.id;
        }

        window.Tawk_API.onLoad = function () {
            document.body.classList.add('ready');

            if (state.display === 'maximized' && typeof window.Tawk_API.maximize === 'function') {
                window.Tawk_API.maximize();
            }
        };

        var script = document.createElement('script');
        script.async = true;
        script.src = state.embed;
        script.charset = 'UTF-8';
        script.setAttribute('crossorigin', '*');
        script.onerror = function () {
            failed(state);
        };

        document.head.appendChild(script);

        // A script that loads but never calls back leaves a customer staring
        // at "one moment" forever, which is the worst thing a support page
        // can do. Say so instead, and give them the way round it.
        window.setTimeout(function () {
            failed(state);
        }, GIVE_UP_AFTER);
    }

    // One call for the whole page: each one travels the browser to the panel
    // to the plugin and back.
    fetch('./action/state', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: '{}'
    }).then(function (response) {
        if (!response.ok) {
            throw new Error('The panel answered ' + response.status);
        }

        return response.json();
    }).then(function (payload) {
        var state = (payload && payload.result && payload.result.data) || {};

        if (!state.configured) {
            say('Live chat is not set up yet', [
                state.message || 'Your hosting provider has not connected a chat account to this panel.'
            ]);

            return;
        }

        load(state);
    }).catch(function () {
        say('Live chat is not answering', [
            'This panel could not reach the plugin that runs the chat widget. Try again in a moment, or use another way to contact support.'
        ]);
    });
})();
