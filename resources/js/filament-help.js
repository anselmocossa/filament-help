/*
 * filament-help: the topics panel, the ? dots (help mode) and the guided tour.
 * Plain JavaScript, no dependencies. The server renders the panel and a JSON
 * payload (dots, tours, texts) on every page; this script wires them up and
 * survives Livewire's SPA navigation and re-renders.
 */
(function () {
    'use strict';

    if (window.FilamentHelp) {
        return;
    }

    var MODE_KEY = 'filament-help:mode';
    var UI_SELECTOR = '.fi-help-ui, .fi-help-dots, .fi-help-popover, .fi-help-tour';

    var state = {
        config: null,
        mode: false,
        popover: null, // { node, anchor, dot }
        tour: null, // { steps, index, node, hole, pop }
        lastFocus: null,
        layer: null,
        observer: null,
        frame: 0,
        searchTimer: 0,
        searchToken: 0,
    };

    var dots = new Map(); // target element -> { dot, tag }

    function $(selector, root) {
        return (root || document).querySelector(selector);
    }

    function $$(selector, root) {
        return Array.prototype.slice.call((root || document).querySelectorAll(selector));
    }

    function text(key, replace) {
        var labels = (state.config && state.config.labels) || {};
        var value = labels[key] !== undefined ? String(labels[key]) : key;

        Object.keys(replace || {}).forEach(function (name) {
            value = value.replace(':' + name, replace[name]);
        });

        return value;
    }

    function make(tag, className, content) {
        var node = document.createElement(tag);

        if (className) {
            node.className = className;
        }

        if (content !== undefined && content !== null) {
            node.textContent = content;
        }

        return node;
    }

    function selectorFor(tag) {
        return '[data-help="' + String(tag).replace(/["\\]/g, '\\$&') + '"]';
    }

    function isShown(element) {
        if (!element || !element.isConnected) {
            return false;
        }

        var rect = element.getBoundingClientRect();

        return rect.width > 0 || rect.height > 0;
    }

    function findTarget(tag) {
        var matches = $$(selectorFor(tag));

        for (var i = 0; i < matches.length; i++) {
            if (isShown(matches[i])) {
                return matches[i];
            }
        }

        return null;
    }

    function labelOf(element, tag) {
        var node =
            $('.fi-fo-field-label-content', element) ||
            $('.fi-in-entry-label', element) ||
            $('.fi-ta-header-cell-label', element) ||
            $('label', element);
        var label;

        if (node) {
            // Sem a marca de obrigatório (<sup>*</sup>) do Filament: o título do balão é só o rótulo.
            var copy = node.cloneNode(true);

            $$('.fi-fo-field-label-required-mark, sup', copy).forEach(function (mark) {
                mark.remove();
            });
            label = copy.textContent;
        } else {
            label = element.getAttribute('aria-label') || element.textContent;
        }

        label = (label || '').replace(/\s+/g, ' ').replace(/\s*\*+\s*$/, '').trim();

        return label || String(tag).split('.').pop();
    }

    function load() {
        var node = $('[data-help-payload]');

        cleanup();

        try {
            state.config = node ? JSON.parse(node.textContent) : null;
        } catch (error) {
            state.config = null;
        }

        if (!state.config) {
            return;
        }

        var hasDots = Object.keys(state.config.hotspots || {}).length > 0;

        if (hasDots && window.sessionStorage.getItem(MODE_KEY) === '1') {
            setMode(true);
        }
    }

    function cleanup() {
        closePopover();
        endTour(false);
        removeDots();

        state.mode = false;
        state.config = null;
    }

    /* Side panel */

    function panel() {
        return $('[data-help-panel]');
    }

    function openPanel(trigger) {
        var node = panel();

        if (!node) {
            return;
        }

        closePopover();
        state.lastFocus = trigger || document.activeElement;
        node.hidden = false;
        $('[data-help-backdrop]').hidden = false;

        var heading = $('.fi-header-heading');
        var label = (heading && heading.textContent.trim()) || (state.config && state.config.fallbackLabel) || '';

        $('[data-help-screen-label]', node).textContent = label;

        $$('[data-help-trigger]').forEach(function (button) {
            button.setAttribute('aria-expanded', 'true');
        });

        var close = $('[data-help-close]', node);

        if (close) {
            close.focus();
        }
    }

    function closePanel() {
        var node = panel();

        if (!node || node.hidden) {
            return;
        }

        node.hidden = true;
        $('[data-help-backdrop]').hidden = true;

        $$('[data-help-trigger]').forEach(function (button) {
            button.setAttribute('aria-expanded', 'false');
        });

        resetSearch();

        if (state.lastFocus && state.lastFocus.isConnected && typeof state.lastFocus.focus === 'function') {
            state.lastFocus.focus();
        }
    }

    function isPanelOpen() {
        var node = panel();

        return !!node && !node.hidden;
    }

    function togglePanel(trigger) {
        isPanelOpen() ? closePanel() : openPanel(trigger);
    }

    /* Search */

    function resetSearch() {
        var input = $('[data-help-search]');

        if (input) {
            input.value = '';
        }

        var topics = $('[data-help-topics]');
        var results = $('[data-help-results]');

        if (topics) {
            topics.hidden = false;
        }

        if (results) {
            results.hidden = true;
        }
    }

    function search(query) {
        var topics = $('[data-help-topics]');
        var results = $('[data-help-results]');
        var list = $('[data-help-results-list]');

        if (!topics || !results || !list) {
            return;
        }

        query = query.trim();

        if (query === '' || !state.config || !state.config.searchUrl) {
            topics.hidden = false;
            results.hidden = true;

            return;
        }

        var token = ++state.searchToken;

        window
            .fetch(state.config.searchUrl + '?q=' + encodeURIComponent(query), {
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            })
            .then(function (response) {
                return response.ok ? response.json() : { results: [] };
            })
            .then(function (data) {
                if (token !== state.searchToken) {
                    return;
                }

                list.textContent = '';

                if (!data.results || data.results.length === 0) {
                    list.appendChild(make('p', 'fi-help-empty', text('no_results')));
                }

                (data.results || []).forEach(function (item) {
                    var details = make('details', 'fi-help-topic');
                    var summary = make('summary', 'fi-help-topic-title', item.title);
                    var body = make('div', 'fi-help-topic-body');

                    if (item.description) {
                        body.appendChild(make('p', null, item.description));
                    }

                    var link = make('a', 'fi-help-link', text('more') + ' \u2192');

                    link.href = item.url;

                    if (item.external) {
                        link.target = '_blank';
                        link.rel = 'noopener';
                    }

                    body.appendChild(link);
                    details.appendChild(summary);
                    details.appendChild(body);
                    list.appendChild(details);
                });

                topics.hidden = true;
                results.hidden = false;
            })
            .catch(function () {});
    }

    /* Help mode: the ? dots */

    function ensureLayer() {
        if (!state.layer || !state.layer.isConnected) {
            state.layer = make('div', 'fi-help-dots');
            document.body.appendChild(state.layer);
        }

        return state.layer;
    }

    function removeDots() {
        dots.clear();

        if (state.layer) {
            state.layer.remove();
            state.layer = null;
        }

        if (state.observer) {
            state.observer.disconnect();
            state.observer = null;
        }
    }

    // A faixa fica por baixo da barra de cima do painel, nunca por cima dela.
    function placeBanner() {
        var banner = $('[data-help-banner]');

        var root = document.documentElement;

        if (!banner || banner.hidden) {
            root.style.removeProperty('--fi-help-banner-height');
            root.classList.remove('fi-help-mode');

            return;
        }

        var topbar = $('.fi-topbar') || $('.fi-topbar-ctn');
        var bottom = topbar ? Math.max(0, topbar.getBoundingClientRect().bottom) : 0;

        banner.style.top = bottom + 'px';
        // O conteúdo desce a altura da faixa, para ela não tapar as migalhas nem o título.
        root.style.setProperty('--fi-help-banner-height', banner.offsetHeight + 'px');
        root.classList.add('fi-help-mode');
    }

    window.addEventListener('resize', placeBanner);
    window.addEventListener('scroll', placeBanner, { passive: true });
    document.addEventListener('livewire:navigated', placeBanner);

    function setMode(on) {
        state.mode = !!on && !!state.config;

        var banner = $('[data-help-banner]');

        if (banner) {
            banner.hidden = !state.mode;
            placeBanner();
        }

        if (state.mode) {
            window.sessionStorage.setItem(MODE_KEY, '1');
            ensureLayer();
            watch();
            sync();
        } else {
            window.sessionStorage.removeItem(MODE_KEY);
            closePopover();
            removeDots();
        }
    }

    function watch() {
        if (state.observer) {
            return;
        }

        // Livewire re-renders and new rows add or drop targets: look again.
        state.observer = new MutationObserver(function (records) {
            var relevant = records.some(function (record) {
                return !(record.target.closest && record.target.closest(UI_SELECTOR));
            });

            if (relevant) {
                schedule();
            }
        });

        state.observer.observe(document.body, { childList: true, subtree: true });
    }

    function schedule() {
        if (state.frame) {
            return;
        }

        state.frame = window.requestAnimationFrame(function () {
            state.frame = 0;
            sync();
            followPopover();
            followTour();
        });
    }

    function sync() {
        if (!state.mode || !state.config) {
            return;
        }

        var layer = ensureLayer();
        var seen = new Set();

        Object.keys(state.config.hotspots).forEach(function (tag) {
            $$(selectorFor(tag)).forEach(function (target) {
                seen.add(target);

                var entry = dots.get(target);

                if (!entry) {
                    var dot = make('button', 'fi-help-dot', '?');

                    dot.type = 'button';
                    dot.setAttribute('data-help-dot', tag);
                    dot.setAttribute('aria-label', text('dot') + ': ' + labelOf(target, tag));
                    layer.appendChild(dot);
                    entry = { dot: dot, tag: tag };
                    dots.set(target, entry);
                }

                var rect = target.getBoundingClientRect();
                var visible = rect.width > 0 || rect.height > 0;

                entry.dot.hidden = !visible;

                if (visible) {
                    entry.dot.style.left = rect.right + window.scrollX - 12 + 'px';
                    entry.dot.style.top = rect.top + window.scrollY - 10 + 'px';
                }
            });
        });

        dots.forEach(function (entry, target) {
            if (!seen.has(target) || !target.isConnected) {
                entry.dot.remove();
                dots.delete(target);
            }
        });
    }

    /* Popover of a dot */

    function placePopover(node, rect) {
        var margin = 8;
        var width = node.offsetWidth;
        var height = node.offsetHeight;
        var left = Math.min(Math.max(rect.left, margin), Math.max(margin, window.innerWidth - width - margin));
        var top = rect.bottom + margin;

        if (top + height > window.innerHeight - margin) {
            top = rect.top - height - margin;
        }

        node.style.left = left + 'px';
        node.style.top = Math.min(Math.max(top, margin), Math.max(margin, window.innerHeight - height - margin)) + 'px';
    }

    function closePopover() {
        if (state.popover) {
            state.popover.node.remove();
            state.popover = null;
        }
    }

    function openPopover(dot) {
        var tag = dot.getAttribute('data-help-dot');
        var hotspot = state.config && state.config.hotspots[tag];
        var anchor = null;

        dots.forEach(function (entry, target) {
            if (entry.dot === dot) {
                anchor = target;
            }
        });

        if (!hotspot) {
            return;
        }

        var reopen = state.popover && state.popover.dot === dot;

        closePopover();

        if (reopen) {
            return;
        }

        var node = make('div', 'fi-help-popover');

        node.setAttribute('role', 'dialog');
        node.setAttribute('aria-label', labelOf(anchor || dot, tag));
        node.appendChild(make('h3', 'fi-help-popover-title', labelOf(anchor || dot, tag)));
        node.appendChild(make('p', 'fi-help-popover-text', hotspot.text));

        if (hotspot.url) {
            var more = make('a', 'fi-help-popover-more', text('more') + ' \u2192');

            more.href = hotspot.url;

            if (hotspot.external) {
                more.target = '_blank';
                more.rel = 'noopener';
            }

            node.appendChild(more);
        }

        document.body.appendChild(node);
        state.popover = { node: node, anchor: anchor, dot: dot };
        placePopover(node, dot.getBoundingClientRect());
    }

    function followPopover() {
        if (state.popover) {
            if (state.popover.dot.isConnected && !state.popover.dot.hidden) {
                placePopover(state.popover.node, state.popover.dot.getBoundingClientRect());
            } else {
                closePopover();
            }
        }
    }

    /* Guided tour */

    function startTour(tour) {
        closePanel();
        closePopover();
        endTour(false);

        var steps = (tour.steps || []).filter(function (step) {
            return findTarget(step.target) !== null;
        });

        var node = make('div', 'fi-help-tour');
        var pop = make('div', 'fi-help-popover');

        node.appendChild(make('div', 'fi-help-tour-block'));
        pop.setAttribute('role', 'dialog');

        if (steps.length === 0) {
            pop.appendChild(make('p', 'fi-help-popover-text', text('no_steps')));

            var buttons = make('div', 'fi-help-popover-buttons');
            var close = make('button', 'fi-help-button fi-help-button-primary', text('close'));

            close.type = 'button';
            close.addEventListener('click', function () {
                endTour(true);
            });
            buttons.appendChild(close);
            pop.appendChild(buttons);
            node.appendChild(pop);
            document.body.appendChild(node);
            state.tour = { steps: [], index: 0, node: node, hole: null, pop: pop };
            pop.style.left = Math.max(8, (window.innerWidth - pop.offsetWidth) / 2) + 'px';
            pop.style.top = Math.max(8, (window.innerHeight - pop.offsetHeight) / 3) + 'px';
            close.focus();

            return;
        }

        var hole = make('div', 'fi-help-tour-hole');

        node.appendChild(hole);
        node.appendChild(pop);
        document.body.appendChild(node);
        state.tour = { steps: steps, index: 0, node: node, hole: hole, pop: pop };
        showStep(0);
    }

    function showStep(index) {
        var tour = state.tour;

        if (!tour) {
            return;
        }

        var step = tour.steps[index];
        var target = step && findTarget(step.target);

        if (!target) {
            // The target went away between steps: skip it.
            if (index < tour.steps.length - 1) {
                tour.steps.splice(index, 1);
                showStep(index);
            } else {
                endTour(true);
            }

            return;
        }

        tour.index = index;
        target.scrollIntoView({ block: 'center', inline: 'nearest' });

        var pop = tour.pop;
        var last = index === tour.steps.length - 1;

        pop.textContent = '';
        pop.setAttribute('aria-label', step.title || '');
        pop.appendChild(make('p', 'fi-help-popover-step', text('step', { n: index + 1, m: tour.steps.length })));

        if (step.title) {
            pop.appendChild(make('h3', 'fi-help-popover-title', step.title));
        }

        if (step.text) {
            pop.appendChild(make('p', 'fi-help-popover-text', step.text));
        }

        var row = make('div', 'fi-help-popover-buttons');
        var end = make('button', 'fi-help-button fi-help-button-link', text('end'));
        var previous = make('button', 'fi-help-button', text('previous'));
        var next = make('button', 'fi-help-button fi-help-button-primary', last ? text('finish') : text('next'));

        [end, previous, next].forEach(function (button) {
            button.type = 'button';
        });

        previous.disabled = index === 0;
        end.addEventListener('click', function () {
            endTour(true);
        });
        previous.addEventListener('click', function () {
            showStep(index - 1);
        });
        next.addEventListener('click', function () {
            last ? endTour(true) : showStep(index + 1);
        });

        row.appendChild(end);
        row.appendChild(make('span', 'fi-help-spacer'));
        row.appendChild(previous);
        row.appendChild(next);
        pop.appendChild(row);

        followTour();
        next.focus();
    }

    function followTour() {
        var tour = state.tour;

        if (!tour || !tour.hole) {
            return;
        }

        var step = tour.steps[tour.index];
        var target = step && findTarget(step.target);

        if (!target) {
            return;
        }

        var rect = target.getBoundingClientRect();
        var pad = 6;

        tour.hole.style.top = rect.top - pad + 'px';
        tour.hole.style.left = rect.left - pad + 'px';
        tour.hole.style.width = rect.width + pad * 2 + 'px';
        tour.hole.style.height = rect.height + pad * 2 + 'px';

        placePopover(tour.pop, { left: rect.left, top: rect.top - pad, bottom: rect.bottom + pad });
    }

    function endTour(restoreFocus) {
        if (!state.tour) {
            return;
        }

        state.tour.node.remove();
        state.tour = null;

        if (restoreFocus && state.lastFocus && state.lastFocus.isConnected && typeof state.lastFocus.focus === 'function') {
            state.lastFocus.focus();
        }
    }

    function chooseTour(trigger) {
        var tours = (state.config && state.config.tours) || [];

        if (tours.length === 0) {
            return;
        }

        if (tours.length === 1) {
            state.lastFocus = trigger;
            startTour(tours[0]);

            return;
        }

        var choices = $('[data-help-tour-choices]');

        if (choices) {
            choices.hidden = !choices.hidden;
            trigger.setAttribute('aria-expanded', choices.hidden ? 'false' : 'true');
        }
    }

    /* Events (delegated, so they survive page swaps) */

    document.addEventListener('click', function (event) {
        var target = event.target;

        if (!(target instanceof Element)) {
            return;
        }

        var control = target.closest(
            '[data-help-trigger], [data-help-close], [data-help-backdrop], [data-help-start-mode], [data-help-start-tour], [data-help-tour-choice], [data-help-exit-mode], [data-help-dot]'
        );

        if (!control) {
            if (state.popover && !target.closest('.fi-help-popover')) {
                closePopover();
            }

            return;
        }

        if (control.hasAttribute('data-help-dot')) {
            event.preventDefault();
            event.stopPropagation();
            openPopover(control);
        } else if (control.hasAttribute('data-help-trigger')) {
            togglePanel(control);
        } else if (control.hasAttribute('data-help-close') || control.hasAttribute('data-help-backdrop')) {
            closePanel();
        } else if (control.hasAttribute('data-help-start-mode')) {
            closePanel();
            setMode(true);
        } else if (control.hasAttribute('data-help-exit-mode')) {
            setMode(false);
        } else if (control.hasAttribute('data-help-start-tour')) {
            chooseTour(control);
        } else if (control.hasAttribute('data-help-tour-choice')) {
            var tour = state.config && state.config.tours[parseInt(control.getAttribute('data-help-tour-choice'), 10)];

            if (tour) {
                state.lastFocus = $('[data-help-trigger]');
                startTour(tour);
            }
        }
    });

    document.addEventListener(
        'keydown',
        function (event) {
            if (event.key === 'Escape') {
                if (state.popover) {
                    closePopover();
                } else if (state.tour) {
                    endTour(true);
                } else if (isPanelOpen()) {
                    closePanel();
                } else {
                    return;
                }

                event.stopPropagation();

                return;
            }

            if (event.key === 'Tab' && state.tour) {
                var focusable = $$('button:not(:disabled)', state.tour.pop);

                if (focusable.length === 0) {
                    return;
                }

                var first = focusable[0];
                var final = focusable[focusable.length - 1];

                if (event.shiftKey && document.activeElement === first) {
                    event.preventDefault();
                    final.focus();
                } else if (!event.shiftKey && document.activeElement === final) {
                    event.preventDefault();
                    first.focus();
                }
            }
        },
        true
    );

    document.addEventListener('input', function (event) {
        if (event.target instanceof Element && event.target.matches('[data-help-search]')) {
            var value = event.target.value;

            window.clearTimeout(state.searchTimer);
            state.searchTimer = window.setTimeout(function () {
                search(value);
            }, 250);
        }
    });

    window.addEventListener('resize', schedule);
    window.addEventListener('scroll', schedule, true);

    document.addEventListener('livewire:navigating', cleanup);
    document.addEventListener('livewire:navigated', load);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', load);
    } else {
        load();
    }

    window.FilamentHelp = {
        open: function () {
            openPanel($('[data-help-trigger]'));
        },
        close: closePanel,
        mode: setMode,
    };
})();
