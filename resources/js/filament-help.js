/*
 * filament-help: the dark help panel (topics and learning), the ? dots and the
 * guided tour. Plain JavaScript, no dependencies. The server renders the panel
 * and a JSON payload (dots, tours, texts) on every page; this script wires them
 * up and survives Livewire's SPA navigation and re-renders.
 */
(function () {
    'use strict';

    if (window.FilamentHelp) {
        return;
    }

    var UI_KEY = 'filament-help:ui';
    var UI_SELECTOR = '.fi-help-ui, .fi-help-dots, .fi-help-callout, .fi-help-popover, .fi-help-tour';

    var state = {
        config: null,
        ui: { open: false, collapsed: false, tab: 'topics' },
        selected: null, // tag of the selected topic
        query: '',
        listKey: '',
        popover: null, // { node, dot, tag }
        tour: null, // { steps, index, node, hole, pop }
        lastFocus: null,
        layer: null,
        observer: null,
        frame: 0,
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

    /*
     * Filament draws its topbar with no hook for an attribute on the items: tag them here, so a help
     * file can explain them like any other component ({product}.topbar.search and so on; the ? button
     * tags itself). Again on every sync and tour: a Livewire update of the topbar morphs the
     * attributes away.
     */
    var TOPBAR = [
        ['search', '.fi-topbar .fi-global-search-field', 'topbar_search'],
        ['notifications', '.fi-topbar .fi-topbar-database-notifications-btn', 'topbar_notifications'],
        ['user-menu', '.fi-topbar .fi-user-menu-trigger', 'topbar_user_menu'],
        ['sidebar', '.fi-topbar .fi-topbar-open-sidebar-btn', 'topbar_sidebar'],
    ];

    function tagTopbar() {
        var product = state.config && state.config.product;

        if (!product) {
            return;
        }

        TOPBAR.forEach(function (item) {
            var element = $(item[1]);

            if (element && !element.hasAttribute('data-help')) {
                element.setAttribute('data-help', product + '.topbar.' + item[0]);
                element.setAttribute('data-help-label', text(item[2]));
            }
        });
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
        // An element can name itself for the panel, without changing what a screen reader hears.
        if (element.getAttribute('data-help-label')) {
            return element.getAttribute('data-help-label').replace(/\s+/g, ' ').trim();
        }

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

    // Buttons, links and actions get the dot above them; fields and columns at the top right.
    function isAction(target, tag) {
        return /\.actions\./.test(tag) || /^(BUTTON|A)$/.test(target.tagName) || !!target.closest('.fi-ac-action, .fi-btn');
    }

    function normalise(value) {
        return String(value || '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase();
    }

    /* Panel state: open, collapsed, tab. Remembered for the session. */

    function readUi() {
        try {
            var saved = JSON.parse(window.sessionStorage.getItem(UI_KEY) || 'null');

            if (saved && typeof saved === 'object') {
                state.ui = {
                    open: !!saved.open,
                    collapsed: !!saved.collapsed,
                    tab: saved.tab === 'learning' ? 'learning' : 'topics',
                };
            }
        } catch (error) {}
    }

    function setUi(patch) {
        Object.keys(patch).forEach(function (key) {
            state.ui[key] = patch[key];
        });

        try {
            window.sessionStorage.setItem(UI_KEY, JSON.stringify(state.ui));
        } catch (error) {}

        applyUi();
    }

    function dotsOn() {
        return !!state.config && state.ui.open && state.ui.tab === 'topics';
    }

    function applyUi() {
        var root = document.documentElement;
        var node = $('[data-help-panel]');
        var ui = state.ui;

        if (node && ui.open) {
            root.setAttribute('data-fi-help', ui.collapsed ? 'collapsed' : 'open');
        } else {
            root.removeAttribute('data-fi-help');
        }

        if (!node) {
            return;
        }

        node.hidden = !ui.open;
        node.classList.toggle('is-collapsed', ui.collapsed);

        $$('[data-help-tab]', node).forEach(function (section) {
            section.hidden = section.getAttribute('data-help-tab') !== ui.tab;
        });

        $$('[data-help-tab-button]', node).forEach(function (button) {
            var active = button.getAttribute('data-help-tab-button') === ui.tab;

            button.classList.toggle('is-active', active);
            button.setAttribute('aria-pressed', active ? 'true' : 'false');
        });

        var collapse = $('[data-help-collapse]', node);

        if (collapse) {
            collapse.setAttribute('aria-label', text(ui.collapsed ? 'expand' : 'collapse'));
            collapse.title = text(ui.collapsed ? 'expand' : 'collapse');
            $('[data-help-collapse-icon="collapse"]', collapse).hidden = ui.collapsed;
            $('[data-help-collapse-icon="expand"]', collapse).hidden = !ui.collapsed;
        }

        $$('[data-help-trigger]').forEach(function (button) {
            button.setAttribute('aria-expanded', ui.open && !ui.collapsed ? 'true' : 'false');
        });

        if (ui.open) {
            watch();
        } else {
            unwatch();
        }

        if (!dotsOn()) {
            closePopover();
            removeDots();
        }

        schedule();
        window.requestAnimationFrame(sync);
    }

    function load() {
        var node = $('[data-help-payload]');

        cleanup();

        try {
            state.config = node ? JSON.parse(node.textContent) : null;
        } catch (error) {
            state.config = null;
        }

        readUi();
        tagTopbar();

        // On the help page itself the topics are what is on screen: the panel starts closed there. The
        // saved state is kept, so it opens again on the next screen; the ? button still opens it here.
        if ($('[data-help-doc]')) {
            state.ui.open = false;
        }

        var empty = $('[data-help-search]');

        if (empty) {
            empty.value = '';
        }

        state.query = '';
        applyUi();
        initLessons();
    }

    /*
     * The lesson page: the video player saves the progress at every 10 % milestone and at the end;
     * "Mark as watched" saves at once. The server only lets the percentage go up.
     */
    function initLessons() {
        $$('[data-help-lesson]').forEach(function (root) {
            if (root.getAttribute('data-help-ready')) {
                return;
            }

            root.setAttribute('data-help-ready', '1');

            var config;

            try {
                config = JSON.parse(root.getAttribute('data-help-lesson-config') || '{}');
            } catch (error) {
                return;
            }

            var video = $('[data-help-video]', root);
            var errorNode = $('[data-help-video-error]', root);
            var statusNode = $('[data-help-lesson-status]', root);
            var badge = $('[data-help-seen-badge]', root);
            var mark = $('[data-help-mark]', root);
            var sent = config.percentage || 0;
            var current = { percentage: config.percentage || 0, seen: !!config.seen };

            function render() {
                var label = config.duration || '';

                if (current.percentage > 0 && !current.seen) {
                    label += (label ? ' \u00b7 ' : '') + String(config.labels.watched).replace(':percentage', current.percentage);
                }

                if (statusNode) {
                    statusNode.textContent = label;
                }

                if (badge) {
                    badge.hidden = !current.seen;
                }

                if (mark) {
                    mark.hidden = current.seen;
                }

                if (current.seen) {
                    var item = document.querySelector('[data-help-path-item="' + (window.CSS && CSS.escape ? CSS.escape(config.path) : config.path) + '"]');

                    if (item) {
                        item.classList.add('is-seen');
                    }
                }

                var total = $$('[data-help-path-item]').length;
                var counter = $('[data-help-path-count]');

                if (counter) {
                    counter.textContent = String(config.labels.count)
                        .replace(':seen', $$('[data-help-path-item].is-seen').length)
                        .replace(':total', total);
                }
            }

            function save(percentage, seen) {
                var token = document.querySelector('meta[name="csrf-token"]');
                var body = { path: config.path, percentage: Math.max(0, Math.min(100, Math.round(percentage))) };

                if (seen) {
                    body.seen = true;
                }

                return fetch(config.saveUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': token ? token.getAttribute('content') : '',
                    },
                    body: JSON.stringify(body),
                })
                    .then(function (response) {
                        return response.ok ? response.json() : null;
                    })
                    .then(function (result) {
                        if (result) {
                            current = result;
                            render();
                        }
                    })
                    .catch(function () {});
            }

            if (video) {
                video.addEventListener('timeupdate', function () {
                    if (!video.duration) {
                        return;
                    }

                    var milestone = Math.floor((video.currentTime / video.duration) * 100 / 10) * 10;

                    if (milestone > sent) {
                        sent = milestone;
                        save(milestone, false);
                    }
                });

                video.addEventListener('ended', function () {
                    sent = 100;
                    save(100, false);
                });

                video.addEventListener('error', function () {
                    video.hidden = true;

                    if (errorNode) {
                        errorNode.hidden = false;
                    }
                });
            }

            if (mark) {
                mark.addEventListener('click', function () {
                    save(Math.max(current.percentage, sent), true);
                });
            }

            render();
        });
    }

    function cleanup() {
        closePopover();
        endTour(false);
        removeDots();
        unwatch();

        state.config = null;
        state.selected = null;
        state.listKey = '';
    }

    function togglePanel() {
        var ui = state.ui;

        if (!ui.open) {
            setUi({ open: true, collapsed: false });
        } else if (ui.collapsed) {
            setUi({ collapsed: false });
        } else {
            closePanel();
        }
    }

    function closePanel() {
        closePopover();
        state.selected = null;
        setUi({ open: false, collapsed: false });
    }

    /* Topics list: one row per ? present on this screen */

    function topicItems() {
        var hotspots = (state.config && state.config.hotspots) || {};
        var items = [];

        Object.keys(hotspots).forEach(function (tag) {
            var target = findTarget(tag);

            if (target) {
                items.push({ tag: tag, title: labelOf(target, tag), text: hotspots[tag].text });
            }
        });

        return items;
    }

    function renderList() {
        var list = $('[data-help-list]');
        var empty = $('[data-help-empty]');

        if (!list || !state.config) {
            return;
        }

        var items = topicItems();
        var key = JSON.stringify(items);

        if (key !== state.listKey) {
            state.listKey = key;
            list.textContent = '';

            items.forEach(function (item) {
                var row = make('li', 'fi-help-row');
                var button = make('button', 'fi-help-row-button');

                row.setAttribute('data-help-row', item.tag);
                button.type = 'button';
                button.appendChild(make('span', 'fi-help-row-title', item.title));
                button.appendChild(make('span', 'fi-help-row-text', item.text));
                row.appendChild(button);
                list.appendChild(row);
            });
        }

        if (empty) {
            empty.hidden = items.length > 0;
        }

        markSelected();
        applyFilter();
    }

    function applyFilter() {
        var query = normalise(state.query).trim();

        $$('[data-help-row]').forEach(function (row) {
            row.hidden = query !== '' && normalise(row.textContent).indexOf(query) === -1;
        });
    }

    function markSelected() {
        $$('[data-help-row]').forEach(function (row) {
            var on = row.getAttribute('data-help-row') === state.selected;

            row.classList.toggle('is-selected', on);
            $('button', row).setAttribute('aria-pressed', on ? 'true' : 'false');
        });

        dots.forEach(function (entry) {
            entry.dot.classList.toggle('is-selected', entry.tag === state.selected);
        });
    }

    function select(tag, fromDot) {
        state.selected = tag;
        markSelected();

        var row = $('[data-help-row="' + tag.replace(/["\\]/g, '\\$&') + '"]');

        if (row && !row.hidden) {
            row.scrollIntoView({ block: 'nearest' });
        }

        if (fromDot) {
            return;
        }

        var target = findTarget(tag);

        if (!target) {
            return;
        }

        target.scrollIntoView({ block: 'center', inline: 'nearest' });
        sync();

        var entry = dots.get(target);

        if (entry) {
            openCallout(entry.dot, true);
        }
    }

    /* The ? dots */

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

    function unwatch() {
        if (state.observer) {
            state.observer.disconnect();
            state.observer = null;
        }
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
        if (!state.config || !state.ui.open) {
            return;
        }

        tagTopbar();
        renderList();

        if (!dotsOn()) {
            return;
        }

        var layer = ensureLayer();
        var seen = new Set();

        Object.keys(state.config.hotspots).forEach(function (tag) {
            // One ? per tag: an action repeated on every row (view, edit) gets its dot on the first visible row only.
            var first = $$(selectorFor(tag)).find(function (candidate) {
                var box = candidate.getBoundingClientRect();

                return box.width > 0 || box.height > 0;
            });

            (first ? [first] : []).forEach(function (target) {
                seen.add(target);

                var entry = dots.get(target);

                if (!entry) {
                    var dot = make('button', 'fi-help-dot', '?');

                    dot.type = 'button';
                    dot.setAttribute('data-help-dot', tag);
                    dot.setAttribute('aria-label', text('dot') + ': ' + labelOf(target, tag));
                    dot.classList.toggle('is-selected', tag === state.selected);
                    layer.appendChild(dot);
                    entry = { dot: dot, tag: tag, action: isAction(target, tag) };
                    dots.set(target, entry);
                }

                var rect = target.getBoundingClientRect();
                var visible = rect.width > 0 || rect.height > 0;

                entry.dot.hidden = !visible;

                if (visible) {
                    placeDot(entry, rect);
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

    /*
     * Where a dot goes, in viewport coordinates (the layer adds the scroll). An action gets its dot centred above
     * it and a field on its top-right corner. A dot never leaves the viewport: an element at the very top (the
     * buttons of the topbar) has no room above it, so its dot drops onto its top-right corner, kept 2px from the
     * top edge; a dot at the right edge is pulled back in.
     */
    var DOT_SIZE = 20;
    var DOT_EDGE = 2;

    function placeDot(entry, rect) {
        var left = rect.right - 12;
        var top = rect.top - 10;

        if (entry.action && rect.top - 24 >= DOT_EDGE) {
            left = rect.left + rect.width / 2 - 10;
            top = rect.top - 24;
        }

        left = Math.min(Math.max(left, DOT_EDGE), window.innerWidth - DOT_SIZE - DOT_EDGE);
        top = Math.max(top, DOT_EDGE);

        entry.dot.style.left = left + window.scrollX + 'px';
        entry.dot.style.top = top + window.scrollY + 'px';
    }

    /* The callout of a dot */

    function placeCallout(node, rect) {
        var margin = 8;
        var panel = $('[data-help-panel]');
        var usable = window.innerWidth - (panel && !panel.hidden ? panel.offsetWidth : 0);
        var width = node.offsetWidth;
        var height = node.offsetHeight;
        var centre = rect.left + rect.width / 2;
        var left = Math.min(Math.max(centre - width / 2, margin), Math.max(margin, usable - width - margin));
        var below = rect.bottom + 10;
        var above = false;

        if (below + height > window.innerHeight - margin && rect.top - height - 10 > margin) {
            below = rect.top - height - 10;
            above = true;
        }

        node.classList.toggle('is-above', above);
        node.style.left = left + 'px';
        node.style.top = Math.min(Math.max(below, margin), Math.max(margin, window.innerHeight - height - margin)) + 'px';
        node.style.setProperty('--fi-help-caret', Math.min(Math.max(centre - left, 16), width - 16) + 'px');
    }

    function closePopover() {
        if (state.popover) {
            state.popover.node.remove();
            state.popover = null;
        }
    }

    function openCallout(dot, keep) {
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

        if (reopen && !keep) {
            return;
        }

        var title = labelOf(anchor || dot, tag);
        var node = make('div', 'fi-help-callout');
        var header = make('div', 'fi-help-callout-header');
        var close = make('button', 'fi-help-callout-close', '\u00d7');
        var body = make('div', 'fi-help-callout-body');

        node.setAttribute('role', 'dialog');
        node.setAttribute('aria-label', title);
        close.type = 'button';
        close.setAttribute('aria-label', text('close'));
        close.setAttribute('data-help-callout-close', '');
        header.appendChild(make('span', 'fi-help-callout-title', title));
        header.appendChild(close);
        body.appendChild(make('h3', 'fi-help-callout-heading', text('definition')));
        body.appendChild(make('p', 'fi-help-callout-text', hotspot.text));

        if (hotspot.url) {
            var more = make('a', 'fi-help-callout-more', text('more'));

            more.href = hotspot.url;

            if (hotspot.external) {
                more.target = '_blank';
                more.rel = 'noopener';
            }

            body.appendChild(more);
        }

        node.appendChild(header);
        node.appendChild(body);
        document.body.appendChild(node);
        state.popover = { node: node, dot: dot, tag: tag };
        placeCallout(node, dot.getBoundingClientRect());
    }

    function followPopover() {
        if (state.popover) {
            if (state.popover.dot.isConnected && !state.popover.dot.hidden) {
                placeCallout(state.popover.node, state.popover.dot.getBoundingClientRect());
            } else {
                closePopover();
            }
        }
    }

    /* Popover placement of a tour step */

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

    /* Guided tour */

    function startTour(tour) {
        setUi({ collapsed: true });
        closePopover();
        endTour(false);
        tagTopbar();

        var steps = (tour.steps || []).filter(function (step) {
            return step.always || findTarget(step.target) !== null;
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

        if (!target && !step.always) {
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

        if (target) {
            target.scrollIntoView({ block: 'center', inline: 'nearest' });
        }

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
            // A step marked `always` whose element is not on the screen: no highlight, the text in the middle.
            tour.hole.style.display = 'none';
            tour.pop.style.left = Math.max(8, (window.innerWidth - tour.pop.offsetWidth) / 2) + 'px';
            tour.pop.style.top = Math.max(8, (window.innerHeight - tour.pop.offsetHeight) / 3) + 'px';

            return;
        }

        tour.hole.style.display = '';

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

    /* Events (delegated, so they survive page swaps) */

    document.addEventListener('click', function (event) {
        var target = event.target;

        if (!(target instanceof Element)) {
            return;
        }

        var control = target.closest(
            '[data-help-trigger], [data-help-close], [data-help-collapse], [data-help-tab-button], [data-help-row] button, [data-help-tour-choice], [data-help-callout-close], [data-help-dot], [data-help-card]'
        );

        if (!control) {
            if (state.popover && !target.closest('.fi-help-callout')) {
                closePopover();
            }

            return;
        }

        if (control.hasAttribute('data-help-dot')) {
            event.preventDefault();
            event.stopPropagation();
            select(control.getAttribute('data-help-dot'), true);
            openCallout(control, false);
        } else if (control.hasAttribute('data-help-trigger')) {
            state.lastFocus = control;
            togglePanel();
        } else if (control.hasAttribute('data-help-close')) {
            closePanel();
        } else if (control.hasAttribute('data-help-collapse')) {
            setUi({ collapsed: !state.ui.collapsed });
        } else if (control.hasAttribute('data-help-tab-button')) {
            closePopover();
            setUi({ tab: control.getAttribute('data-help-tab-button'), collapsed: false });
        } else if (control.hasAttribute('data-help-callout-close')) {
            closePopover();
        } else if (control.matches('[data-help-row] button')) {
            select(control.closest('[data-help-row]').getAttribute('data-help-row'), false);
        } else if (control.hasAttribute('data-help-tour-choice')) {
            var tour = state.config && state.config.tours[parseInt(control.getAttribute('data-help-tour-choice'), 10)];

            markCard(control.closest('[data-help-card]'));

            if (tour) {
                state.lastFocus = $('[data-help-trigger]');
                startTour(tour);
            }
        } else if (control.hasAttribute('data-help-card')) {
            markCard(control);
        }
    });

    function markCard(card) {
        $$('[data-help-card]').forEach(function (other) {
            other.classList.toggle('is-selected', other === card);
        });
    }

    document.addEventListener(
        'keydown',
        function (event) {
            if (event.key === 'Escape') {
                if (state.popover) {
                    closePopover();
                } else if (state.tour) {
                    endTour(true);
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
            state.query = event.target.value;
            applyFilter();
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
            setUi({ open: true, collapsed: false });
        },
        close: closePanel,
    };
})();

/*
 * filament-help: the article page. A copy of the TED Help centre article page: the two columns that
 * close and open (remembered in this browser), the index folders, the toolbar (copy link, share,
 * download as PDF, .md or text), "On this page" with the line and the dot that follow the reading,
 * the copy buttons of headings and code, and "Was this useful?". Plain JavaScript; the server draws
 * the page and this wires it up again after every Livewire navigation.
 */
(function () {
    'use strict';

    if (window.FilamentHelpDoc) {
        return;
    }

    window.FilamentHelpDoc = true;

    var COLUMN_KEYS = { index: 'filament-help.column-index', aside: 'filament-help.column-aside' };

    var doc = null;
    var config = {};
    var toc = null;
    var observer = null;
    var frame = 0;
    var flashTimers = new WeakMap();

    function $(selector, root) {
        return (root || document).querySelector(selector);
    }

    function $$(selector, root) {
        return Array.prototype.slice.call((root || document).querySelectorAll(selector));
    }

    function label(key, fallback) {
        var labels = config.labels || {};

        return labels[key] !== undefined ? String(labels[key]) : fallback;
    }

    /* Columns */

    function readOpen(key) {
        try {
            return window.localStorage.getItem(key) !== 'fechada';
        } catch (error) {
            return true;
        }
    }

    function writeOpen(key, open) {
        try {
            window.localStorage.setItem(key, open ? 'aberta' : 'fechada');
        } catch (error) {
            /* no storage: it only holds for this page */
        }
    }

    function applyColumns() {
        if (doc.getAttribute('data-index') !== 'none') {
            doc.setAttribute('data-index', readOpen(COLUMN_KEYS.index) ? 'open' : 'closed');
        }

        doc.setAttribute('data-aside', readOpen(COLUMN_KEYS.aside) ? 'open' : 'closed');

        $$('[data-help-column]', doc).forEach(function (button) {
            var open = doc.getAttribute('data-' + button.getAttribute('data-help-column')) === 'open';
            var text = label(open ? 'close' : 'open', open ? 'Close' : 'Open') + ' ' + button.getAttribute('data-name');

            button.setAttribute('aria-expanded', open ? 'true' : 'false');
            button.setAttribute('aria-label', text);
            button.title = text;
        });

        window.requestAnimationFrame(function () {
            drawToc();
            readToc();
        });
    }

    function toggleColumn(which) {
        var open = doc.getAttribute('data-' + which) === 'open';

        writeOpen(COLUMN_KEYS[which], !open);
        applyColumns();
    }

    /* The bars stay under the topbar of the panel: measure it, and the bars, for the CSS. */

    function measure() {
        if (!doc) {
            return;
        }

        var top = 0;

        ['.fi-topbar-ctn', '.fi-topbar'].some(function (selector) {
            var node = $(selector);

            if (!node) {
                return false;
            }

            var position = window.getComputedStyle(node).position;

            if (position === 'sticky' || position === 'fixed') {
                top = Math.round(node.getBoundingClientRect().height);

                return true;
            }

            return false;
        });

        doc.style.setProperty('--fh-top', top + 'px');
    }

    function watchSizes() {
        if (observer) {
            observer.disconnect();
            observer = null;
        }

        if (!window.ResizeObserver || !doc) {
            return;
        }

        observer = new ResizeObserver(measure);

        [$('.fi-topbar-ctn'), $('.fi-topbar')].forEach(function (node) {
            if (node) {
                observer.observe(node);
            }
        });
    }

    /* Clipboard and the "done" feedback */

    function copy(text) {
        if (navigator.clipboard && window.isSecureContext !== false) {
            return navigator.clipboard.writeText(text);
        }

        return new Promise(function (resolve, reject) {
            var area = document.createElement('textarea');

            area.value = text;
            area.setAttribute('readonly', '');
            area.style.position = 'fixed';
            area.style.opacity = '0';
            document.body.appendChild(area);
            area.select();

            try {
                document.execCommand('copy') ? resolve() : reject(new Error('copy'));
            } catch (error) {
                reject(error);
            } finally {
                area.remove();
            }
        });
    }

    function flash(button, text) {
        var idle = $('[data-help-icon="idle"]', button);
        var done = $('[data-help-icon="done"]', button);
        var name = $('[data-label]', button);

        if (!idle || !done) {
            return;
        }

        var previous = flashTimers.get(button);

        if (previous) {
            window.clearTimeout(previous.timer);
        } else {
            previous = { text: name ? name.textContent : null };
        }

        idle.hidden = true;
        done.hidden = false;

        if (name && text) {
            name.textContent = text;
        }

        previous.timer = window.setTimeout(function () {
            idle.hidden = false;
            done.hidden = true;

            if (name && previous.text !== null) {
                name.textContent = previous.text;
            }

            flashTimers.delete(button);
        }, 1800);

        flashTimers.set(button, previous);
    }

    function pageUrl() {
        return window.location.href.split('#')[0];
    }

    function readMarkdown() {
        if (!config.markdownUrl) {
            return Promise.resolve(null);
        }

        return fetch(config.markdownUrl, { credentials: 'same-origin', headers: { Accept: 'text/markdown' } }).then(function (response) {
            return response.ok ? response.text() : null;
        });
    }

    function closeMenu() {
        var menu = $('[data-help-menu]', doc || document);
        var button = $('[data-help-act="download"]', doc || document);

        if (menu) {
            menu.hidden = true;
        }

        if (button) {
            button.setAttribute('aria-expanded', 'false');
        }
    }

    function act(button) {
        var which = button.getAttribute('data-help-act');

        if (which === 'link') {
            copy(pageUrl()).then(function () {
                flash(button, label('link_copied', 'Copied'));
            });
        } else if (which === 'share') {
            var url = pageUrl();
            var fallback = function () {
                copy(url).then(function () {
                    flash(button);
                });
            };

            if (navigator.share) {
                navigator.share({ title: config.title, url: url }).catch(fallback);
            } else {
                fallback();
            }
        } else if (which === 'download') {
            var menu = $('[data-help-menu]', doc);
            var open = menu.hidden;

            menu.hidden = !open;
            button.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
    }

    function option(item) {
        var which = item.getAttribute('data-help-opt');
        var trigger = $('[data-help-act="download"]', doc);

        closeMenu();

        if (which === 'pdf') {
            // The PDF comes out of the print window of the browser ("Save as PDF"); the page prints only the article.
            window.setTimeout(function () {
                window.print();
            }, 50);

            return;
        }

        readMarkdown().then(function (text) {
            if (text === null) {
                return;
            }

            if (which === 'markdown') {
                var href = URL.createObjectURL(new Blob([text], { type: 'text/markdown;charset=utf-8' }));
                var link = document.createElement('a');

                link.href = href;
                link.download = (config.filename || 'article') + '.md';
                document.body.appendChild(link);
                link.click();
                link.remove();
                window.setTimeout(function () {
                    URL.revokeObjectURL(href);
                }, 1000);
                flash(trigger, label('downloaded', 'Downloaded'));
            } else {
                copy(text).then(function () {
                    flash(trigger, label('text_copied', 'Text copied'));
                });
            }
        });
    }

    /* Index tree */

    function toggleFolder(button) {
        var item = button.closest('[data-help-folder]');
        var open = item.getAttribute('data-open') !== 'true';
        var children = $(':scope > .fi-help-tree-children', item);

        item.setAttribute('data-open', open ? 'true' : 'false');
        button.setAttribute('aria-expanded', open ? 'true' : 'false');

        if (children) {
            children.hidden = !open;
        }

        var name = button.getAttribute(open ? 'data-label-close' : 'data-label-open');

        if (name) {
            button.setAttribute('aria-label', name);
        }
    }

    /* On this page: the line and the dot follow the reading */

    var BASE = 8;

    function lineX(level) {
        return level <= 2 ? BASE : level === 3 ? BASE + 12 : BASE + 24;
    }

    function setupToc() {
        toc = null;

        var list = $('[data-help-toc-list]', doc);

        if (!list) {
            return;
        }

        var links = $$('a[data-level]', list);

        if (!links.length) {
            return;
        }

        toc = {
            list: list,
            links: links,
            ids: links.map(function (link) {
                return link.getAttribute('data-id');
            }),
            drawing: null,
            reading: { point: 0, from: 0, to: 0 },
            state: { lastY: -1, direction: 0, chosen: -1, holdUntil: 0, limit: 0 },
            clip: null,
            head: null,
        };

        links.forEach(function (link, index) {
            link.style.paddingInlineStart = lineX(Number(link.getAttribute('data-level'))) + 12 + 'px';
            link.addEventListener('click', function () {
                var now = Date.now();

                toc.state.chosen = index;
                toc.state.direction = 0;
                toc.state.holdUntil = now + 900;
                toc.state.limit = now + 2500;
                readToc();
            });
        });

        if (window.ResizeObserver) {
            var watcher = new ResizeObserver(function () {
                drawToc();
            });

            watcher.observe(list);
            toc.watcher = watcher;
        }

        drawToc();
        readToc();
    }

    function svg(name, attributes) {
        var node = document.createElementNS('http://www.w3.org/2000/svg', name);

        Object.keys(attributes || {}).forEach(function (key) {
            node.setAttribute(key, attributes[key]);
        });

        return node;
    }

    function drawToc() {
        if (!toc || !toc.list.isConnected) {
            return;
        }

        var path = '';
        var points = [];
        var previousBottom = 0;
        var previousX = 0;

        toc.links.forEach(function (link, index) {
            var x = lineX(Number(link.getAttribute('data-level'))) + 0.5;
            var style = window.getComputedStyle(link);
            var top = link.offsetTop + parseFloat(style.paddingTop);
            var bottom = link.offsetTop + link.offsetHeight - parseFloat(style.paddingBottom);

            path += index === 0 ? 'M' + x + ' ' + top + ' L' + x + ' ' + bottom : ' L' + previousX + ' ' + previousBottom + ' L' + x + ' ' + top + ' L' + x + ' ' + bottom;
            points.push({ x: x, y: (top + bottom) / 2 });
            previousBottom = bottom;
            previousX = x;
        });

        var width = lineX(4) + 8;
        var height = toc.list.offsetHeight;

        $$('.fi-help-toc-svg', toc.list).forEach(function (node) {
            node.remove();
        });

        var line = svg('svg', { class: 'fi-help-toc-svg fi-help-toc-clip', 'aria-hidden': 'true', width: width, height: height });
        var head = svg('svg', { class: 'fi-help-toc-svg', 'aria-hidden': 'true', width: width, height: height });
        var group = svg('g', { class: 'fi-help-toc-head' });

        line.appendChild(svg('path', { d: path, class: 'fi-help-toc-line' }));
        group.appendChild(svg('circle', { r: '6', class: 'fi-help-toc-halo' }));
        group.appendChild(svg('circle', { r: '4', class: 'fi-help-toc-dot' }));
        head.appendChild(group);
        toc.list.insertBefore(head, toc.list.firstChild);
        toc.list.insertBefore(line, toc.list.firstChild);

        toc.drawing = { points: points, height: height };
        toc.clip = line;
        toc.head = group;
        paintToc();
    }

    function paintToc() {
        if (!toc || !toc.drawing) {
            return;
        }

        var points = toc.drawing.points;
        var reading = toc.reading;
        var point = points[reading.point];

        if (!point) {
            return;
        }

        var fromY = points[reading.from] ? points[reading.from].y : 0;
        var toY = points[reading.to] ? points[reading.to].y : 0;

        toc.clip.style.clipPath = 'inset(' + fromY + 'px 0 ' + Math.max(toc.drawing.height - toY, 0) + 'px 0)';
        toc.head.style.transform = 'translate(' + point.x + 'px, ' + point.y + 'px)';

        toc.links.forEach(function (link, index) {
            if (index === reading.point) {
                link.setAttribute('aria-current', 'location');
            } else {
                link.removeAttribute('aria-current');
            }
        });
    }

    /*
     * The section being read is the one of the last heading that passed the reading line, just under the
     * bars. The last sections, whose heading never reaches that line because the page ends first, share the
     * last stretch of the scroll. The line is lit from the section being read to the last heading in view,
     * and the dot goes ahead, towards where the page is moving.
     */
    function readToc() {
        if (!toc || !doc) {
            return;
        }

        var top = parseFloat(doc.style.getPropertyValue('--fh-top')) || 0;
        var bars = parseFloat(doc.style.getPropertyValue('--fh-bars')) || 0;
        var gap = top + bars + 16;
        var belowBars = gap - 16;
        var line = gap + 8;
        var y = window.scrollY;
        var screen = window.innerHeight;
        var max = document.documentElement.scrollHeight - screen;
        var rects = toc.ids.map(function (id) {
            var node = document.getElementById(id);

            return node ? node.getBoundingClientRect() : null;
        });
        var targets = rects.map(function (rect) {
            return rect ? rect.top + y - line : Number.POSITIVE_INFINITY;
        });
        var beyond = -1;

        targets.some(function (target, index) {
            if (target > max) {
                beyond = index;

                return true;
            }

            return false;
        });

        if (beyond !== -1) {
            var start = beyond > 0 ? Math.min(targets[beyond - 1], max) : 0;
            var count = targets.length - beyond;

            for (var j = 0; j < count; j++) {
                targets[beyond + j] = start + ((max - start) * (j + 1)) / count;
            }
        }

        var current = 0;

        targets.forEach(function (target, index) {
            if (y >= target - 1) {
                current = index;
            }
        });

        var seen = [];

        rects.forEach(function (rect, index) {
            if (rect && rect.top >= belowBars - 1 && rect.top < screen - 8) {
                seen.push(index);
            }
        });

        var from = Math.min(current, seen.length ? seen[0] : current);
        var to = Math.max(current, seen.length ? seen[seen.length - 1] : current);

        var state = toc.state;
        var now = Date.now();

        if (state.lastY < 0) {
            state.lastY = y;
        }

        if (now < state.holdUntil) {
            // The page is still jumping to the section chosen in the list: that jump does not count.
            if (y !== state.lastY) {
                state.holdUntil = Math.min(Math.max(state.holdUntil, now + 200), state.limit);
            }
        } else if (Math.abs(y - state.lastY) >= 1) {
            state.direction = y > state.lastY ? 1 : -1;
            state.chosen = -1;
        }

        state.lastY = y;

        var point = state.chosen >= 0 ? state.chosen : state.direction > 0 ? to : state.direction < 0 ? from : current;

        toc.reading = { point: point, from: Math.min(from, point), to: Math.max(to, point) };
        paintToc();
    }

    function schedule() {
        if (frame) {
            return;
        }

        frame = window.requestAnimationFrame(function () {
            frame = 0;
            readToc();
        });
    }

    /* Was this useful? */

    function voteState(vote, name) {
        $$('[data-help-vote-state]', vote).forEach(function (node) {
            node.hidden = node.getAttribute('data-help-vote-state') !== name;
        });
    }

    function sendVote(vote, useful, comment) {
        var token = $('meta[name="csrf-token"]');

        vote.setAttribute('data-useful', useful ? '1' : '0');

        return fetch(config.voteUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': token ? token.getAttribute('content') : '',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({ path: config.path, useful: useful, comment: comment || undefined }),
        })
            .then(function (response) {
                if (!response.ok) {
                    voteState(vote, 'error');

                    return;
                }

                if (useful || comment !== undefined) {
                    $$('[data-help-vote-thanks]', vote).forEach(function (node) {
                        node.hidden = node.getAttribute('data-help-vote-thanks') !== (useful ? '1' : '0');
                    });
                    voteState(vote, 'thanks');
                } else {
                    voteState(vote, 'comment');
                }
            })
            .catch(function () {
                voteState(vote, 'error');
            });
    }

    /* Start and events */

    function teardown() {
        if (observer) {
            observer.disconnect();
            observer = null;
        }

        if (toc && toc.watcher) {
            toc.watcher.disconnect();
        }

        toc = null;
        doc = null;
    }

    function init() {
        teardown();
        doc = $('[data-help-doc]');

        if (!doc) {
            return;
        }

        try {
            config = JSON.parse(doc.getAttribute('data-help-doc-config') || '{}');
        } catch (error) {
            config = {};
        }

        measure();
        watchSizes();
        applyColumns();
        setupToc();
        measure();
        drawToc();
        readToc();

        // Fonts and images that load late move the headings.
        window.addEventListener('load', function again() {
            window.removeEventListener('load', again);
            measure();
            drawToc();
            readToc();
        });
    }

    document.addEventListener('click', function (event) {
        var target = event.target;

        if (!doc || !(target instanceof Element) || !doc.contains(target)) {
            if (doc && !(target instanceof Element && target.closest('[data-help-menu]'))) {
                closeMenu();
            }

            return;
        }

        var control = target.closest('[data-help-column], [data-help-act], [data-help-opt], [data-help-toggle], [data-help-anchor], [data-help-copy], [data-help-vote-value]');

        if (!control || (control.getAttribute('data-help-act') !== 'download' && !control.hasAttribute('data-help-opt'))) {
            closeMenu();
        }

        if (!control) {
            return;
        }

        if (control.hasAttribute('data-help-column')) {
            toggleColumn(control.getAttribute('data-help-column'));
        } else if (control.hasAttribute('data-help-act')) {
            act(control);
        } else if (control.hasAttribute('data-help-opt')) {
            option(control);
        } else if (control.hasAttribute('data-help-toggle')) {
            toggleFolder(control);
        } else if (control.hasAttribute('data-help-anchor')) {
            var heading = control.closest('[id]');

            if (heading) {
                var url = new URL(window.location.href);

                url.hash = heading.id;
                copy(url.href).then(function () {
                    flash(control);
                });
            }
        } else if (control.hasAttribute('data-help-copy')) {
            var pre = $('pre', control.closest('.fi-help-code'));

            if (pre) {
                copy(pre.textContent || '').then(function () {
                    flash(control);
                });
            }
        } else if (control.hasAttribute('data-help-vote-value')) {
            var vote = control.closest('[data-help-vote]');
            var useful = control.getAttribute('data-help-vote-value') === '1';

            sendVote(vote, useful);
        }
    });

    document.addEventListener('submit', function (event) {
        var form = event.target;

        if (!(form instanceof Element) || !form.matches('.fi-help-vote-form')) {
            return;
        }

        event.preventDefault();

        var vote = form.closest('[data-help-vote]');
        var area = $('textarea', form);

        sendVote(vote, false, area ? area.value.trim() : '');
    });

    document.addEventListener(
        'keydown',
        function (event) {
            if (event.key !== 'Escape' || !doc) {
                return;
            }

            var menu = $('[data-help-menu]', doc);

            if (menu && !menu.hidden) {
                closeMenu();

                var button = $('[data-help-act="download"]', doc);

                if (button) {
                    button.focus();
                }
            }
        },
        true
    );

    window.addEventListener('scroll', schedule, { passive: true });
    window.addEventListener('resize', function () {
        measure();
        drawToc();
        schedule();
    });

    document.addEventListener('livewire:navigating', teardown);
    document.addEventListener('livewire:navigated', init);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
