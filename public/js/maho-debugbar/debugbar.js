(() => {
    'use strict';

    const host = document.getElementById('maho-debugbar');
    const configEl = document.getElementById('maho-debugbar-config');
    if (!host || host.shadowRoot || !configEl) {
        return;
    }

    let config = {};
    try {
        config = JSON.parse(configEl.textContent || '{}');
    } catch (error) {
        return;
    }
    if (!config.profileUrl) {
        return;
    }

    const shadow = host.attachShadow({ mode: 'open' });
    const link = document.createElement('link');
    link.rel = 'stylesheet';
    link.href = config.cssUrl || '';
    shadow.appendChild(link);

    const root = document.createElement('div');
    root.className = 'mmdb';
    root.dataset.theme = initialTheme();
    shadow.appendChild(root);

    const ICONS = {
        home: '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/>',
        route: '<circle cx="6" cy="19" r="3"/><path d="M9 19h8.5a3.5 3.5 0 0 0 0-7h-11a3.5 3.5 0 0 1 0-7H15"/><circle cx="18" cy="5" r="3"/>',
        alert: '<path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
        database: '<ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v6c0 1.7 3.6 3 8 3s8-1.3 8-3V5"/><path d="M4 11v6c0 1.7 3.6 3 8 3s8-1.3 8-3v-6"/>',
        activity: '<path d="M3 12h4l3-8 4 16 3-8h4"/>',
        layout: '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18"/><path d="M9 21V9"/>',
        box: '<path d="m21 8-9-5-9 5 9 5 9-5Z"/><path d="M3 8v8l9 5 9-5V8"/><path d="M12 13v8"/>',
        zap: '<path d="M13 2 4 14h7l-1 8 9-12h-7l1-8Z"/>',
        user: '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        terminal: '<path d="m4 17 6-6-6-6"/><path d="M12 19h8"/>',
        mail: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
        server: '<rect x="3" y="4" width="18" height="8" rx="2"/><rect x="3" y="12" width="18" height="8" rx="2"/><path d="M7 8h.01M7 16h.01"/>',
        bell: '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
        sidebarCollapse: '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M9 3v18"/><path d="m16 15-3-3 3-3"/>',
        sidebarExpand: '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M9 3v18"/><path d="m14 9 3 3-3 3"/>',
        clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        memory: '<rect x="6" y="6" width="12" height="12" rx="2"/><path d="M9 2v4M15 2v4M9 18v4M15 18v4M2 9h4M2 15h4M18 9h4M18 15h4"/>',
        search: '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
        sun: '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
        moon: '<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8Z"/>',
        x: '<path d="M18 6 6 18M6 6l12 12"/>',
        refresh: '<path d="M21 12a9 9 0 1 1-2.6-6.4"/><path d="M21 3v6h-6"/>',
        copy: '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/>',
        arrowRight: '<path d="M5 12h14"/><path d="m13 6 6 6-6 6"/>',
    };

    const SECTIONS = [
        { id: 'overview', label: 'Overview', icon: 'home' },
        { id: 'route', label: 'Route', icon: 'route' },
        { id: 'findings', label: 'Findings', icon: 'alert' },
        { id: 'queries', label: 'Queries', icon: 'database' },
        { id: 'timeline', label: 'Timeline', icon: 'activity' },
        { id: 'events', label: 'Events', icon: 'bell' },
        { id: 'layout', label: 'Layout', icon: 'layout' },
        { id: 'models', label: 'Models', icon: 'box' },
        { id: 'platform', label: 'Platform', icon: 'server' },
        { id: 'history', label: 'History', icon: 'clock' },
        { id: 'cache', label: 'Cache', icon: 'zap' },
        { id: 'session', label: 'Session', icon: 'user' },
        { id: 'logs', label: 'Logs', icon: 'terminal' },
        { id: 'email', label: 'Email', icon: 'mail' },
    ];

    const SQL_KEYWORDS = new Set(
        ('SELECT FROM WHERE AND OR NOT IN IS NULL LIKE ILIKE INSERT INTO VALUES UPDATE SET DELETE JOIN LEFT RIGHT INNER OUTER ON GROUP BY ORDER HAVING LIMIT OFFSET UNION ALL DISTINCT AS CASE WHEN THEN ELSE END EXISTS BETWEEN ASC DESC CREATE TABLE ALTER DROP INDEX PRIMARY KEY FOREIGN REFERENCES DEFAULT RETURNING WITH SHOW EXPLAIN BEGIN COMMIT ROLLBACK LOCK').split(' ')
    );

    const PLACEMENT_KEY = 'mmdb-placement';
    const PLACEMENTS = {
        'top-left': ['16px', 'auto', '16px', 'auto'],
        'top-right': ['auto', '16px', '16px', 'auto'],
        'bottom-left': ['16px', 'auto', 'auto', '16px'],
        'bottom-right': ['auto', '16px', 'auto', '16px'],
    };

    const state = {
        profile: null,
        currentId: config.profileId || '',
        section: 'overview',
        open: false,
        paletteOpen: false,
        paletteIndex: 0,
        paletteCommands: [],
        profiles: [],
        profilesLoaded: false,
        profilesLoading: false,
        profilesReloadPending: false,
        profilesError: null,
        loading: false,
        error: null,
        theme: initialTheme(),
        querySeq: 0,
        queryTab: 'overview',
        platform: null,
        platformLoading: false,
        platformReloadPending: false,
        platformError: null,
        platformMessage: '',
        subTabs: {},
        cacheFilter: 'all',
        cacheTagFilter: 'all',
        eventsAreaFilter: 'all',
        eventsMinMs: 0,
        layoutThreshold: 0,
        collectionsTypeFilter: 'all',
        collectionsKindFilter: 'all',
        collectionsMinMs: 0,
        collectionsSort: 'loads',
        sidebarCollapsed: initialSidebarCollapsed(),
        hideCore: initialHideCore(),
        blocksCacheFilter: 'all',
        historyItems: null,
        historyLoading: false,
        historyClearing: false,
        historyMessage: '',
        historyError: null,
        persistentHistory: config.persistentHistory !== false && config.persistentHistory !== '0' && config.persistentHistory !== 0,
        historyFilters: { method: '', path: '', issues: false, limit: 50 },
    };

    const explainCache = new Map();
    const resultCache = new Map();

    root.innerHTML = ''
        + '<div class="mmdb-launcher" data-role="launcher" role="toolbar" aria-label="Maho Debug Bar">'
        + '<div class="mmdb-brand" title="Maho Debug Bar">'
        + '<span class="mmdb-logo">M</span>'
        + '<span class="mmdb-status-dot" data-role="status"></span>'
        + '<span class="mmdb-brand-title">Maho Debug Bar</span>'
        + '</div>'
        + '<button type="button" class="mmdb-route-btn" data-section="route" data-role="route-btn" title="Request route and controller">'
        + '<span class="mmdb-route-status" data-role="route-status">...</span>'
        + '<span class="mmdb-route-method" data-role="route-method"></span>'
        + '<span class="mmdb-route-text"><strong data-role="route-label"></strong><span data-role="route-sub"></span></span>'
        + '</button>'
        + '<button type="button" class="mmdb-metric-btn" data-section="overview" title="Request overview" aria-label="Open request overview">'
        + icon('clock') + '<span data-role="m-duration">...</span><span class="unit">ms</span></button>'
        + '<button type="button" class="mmdb-metric-btn mmdb-memory-btn" data-section="overview" title="Peak memory usage" aria-label="Open memory overview">'
        + icon('memory') + '<span data-role="m-memory">...</span></button>'
        + '<button type="button" class="mmdb-metric-btn" data-section="queries" title="Inspect SQL queries" aria-label="Open queries inspector">'
        + icon('database') + '<span data-role="m-queries">0</span><span class="unit">q</span></button>'
        + '<button type="button" class="mmdb-metric-btn" data-section="cache" title="Inspect cache activity" aria-label="Open cache inspector">'
        + icon('zap') + '<span data-role="m-cache">0/0</span></button>'
        + '<button type="button" class="mmdb-metric-btn" data-section="findings" title="Inspect findings" aria-label="Open findings inspector">'
        + icon('alert') + '<span data-role="m-errors">0</span><span class="unit">err</span></button>'
        + '<button type="button" class="mmdb-open" data-action="open" title="Open inspector" aria-label="Open inspector">'
        + icon('activity') + '<span>Inspect</span></button>'
        + '</div>'

        + '<section class="mmdb-workspace" data-role="workspace" role="dialog" aria-modal="true" aria-label="Maho Debug Bar inspector" hidden>'
        + '<div class="mmdb-shell">'
        + '<aside class="mmdb-sidebar">'
        + '<div class="mmdb-side-head"><span class="mmdb-logo">M</span>'
        + '<div><div class="mmdb-side-title">Maho Debug Bar</div><div class="mmdb-side-sub">Request inspector</div></div>'
        + '<button type="button" class="mmdb-side-toggle" data-action="toggle-sidebar" data-role="sidebar-toggle" title="Collapse sidebar" aria-label="Collapse sidebar">' + icon('sidebarCollapse') + '</button></div>'
        + '<nav class="mmdb-nav" data-role="nav" aria-label="Inspectors"></nav>'
        + '<div class="mmdb-side-foot">'
        + '<div class="mmdb-side-meta"><span>Profile</span><code data-role="side-profile" title="Click to copy profile ID"></code></div>'
        + '<div class="mmdb-side-meta"><span>PHP</span><span data-role="side-php"></span></div>'
        + '<div class="mmdb-side-meta"><span>Database</span><span data-role="side-db"></span></div>'
        + '<div class="mmdb-side-meta"><span>Cache</span><span data-role="side-cache"></span></div>'
        + '<div class="mmdb-side-meta"><span>Maho</span><span data-role="side-maho"></span></div>'
        + '</div>'
        + '</aside>'
        + '<main class="mmdb-main">'
        + '<header class="mmdb-topbar">'
        + '<div class="mmdb-topbar-title"><h1 data-role="section-title">Overview</h1><p data-role="request-line"></p></div>'
        + '<div class="mmdb-topbar-request">'
        + '<select class="mmdb-select" id="mmdb-profile-select" data-role="profile-select" aria-label="Switch request profile" title="Switch request"></select>'
        + '<button type="button" class="mmdb-refresh-btn" data-action="reload-page" title="Reload page (new request profile)" aria-label="Reload page">'
        + icon('refresh') + '</button></div>'
        + '<div class="mmdb-topbar-actions">'
        + '<button type="button" class="mmdb-cmd-btn" data-action="palette" title="Command palette (Ctrl/Cmd+Shift+P)" aria-label="Open command palette">'
        + icon('search') + '<span>Find</span><kbd>Ctrl Shift P</kbd></button>'
        + '<button type="button" class="mmdb-icon-btn" data-action="theme" data-role="theme-btn" title="Toggle light or dark theme" aria-label="Toggle theme"></button>'
        + '<button type="button" class="mmdb-icon-btn" data-action="close" title="Close inspector (Esc)" aria-label="Close inspector">'
        + icon('x') + '</button>'
        + '</div>'
        + '</header>'
        + '<div class="mmdb-content" data-role="content" tabindex="-1"></div>'
        + '</main>'
        + '</div>'
        + '</section>'

        + '<div class="mmdb-palette-overlay" data-role="palette-overlay" hidden>'
        + '<div class="mmdb-palette" role="dialog" aria-modal="true" aria-label="Command palette">'
        + '<div class="mmdb-palette-input-row">' + icon('search')
        + '<input type="search" data-role="palette-input" placeholder="Jump to an inspector or run a command..." aria-label="Search commands" autocomplete="off" spellcheck="false">'
        + '<kbd>Esc</kbd></div>'
        + '<div class="mmdb-palette-list" data-role="palette-list"></div>'
        + '<div class="mmdb-palette-foot"><span>Up/Down Navigate</span><span>Enter Select</span><span>Ctrl/Cmd Shift P</span></div>'
        + '</div></div>';

    const refs = {
        launcher: root.querySelector('[data-role="launcher"]'),
        status: root.querySelector('[data-role="status"]'),
        routeBtn: root.querySelector('[data-role="route-btn"]'),
        routeStatus: root.querySelector('[data-role="route-status"]'),
        routeMethod: root.querySelector('[data-role="route-method"]'),
        routeLabel: root.querySelector('[data-role="route-label"]'),
        routeSub: root.querySelector('[data-role="route-sub"]'),
        duration: root.querySelector('[data-role="m-duration"]'),
        memory: root.querySelector('[data-role="m-memory"]'),
        memoryBtn: root.querySelector('.mmdb-memory-btn'),
        queries: root.querySelector('[data-role="m-queries"]'),
        cache: root.querySelector('[data-role="m-cache"]'),
        errors: root.querySelector('[data-role="m-errors"]'),
        openBtn: root.querySelector('.mmdb-open'),
        workspace: root.querySelector('[data-role="workspace"]'),
        nav: root.querySelector('[data-role="nav"]'),
        profileSelect: root.querySelector('[data-role="profile-select"]'),
        content: root.querySelector('[data-role="content"]'),
        sectionTitle: root.querySelector('[data-role="section-title"]'),
        requestLine: root.querySelector('[data-role="request-line"]'),
        sideProfile: root.querySelector('[data-role="side-profile"]'),
        sidebarToggle: root.querySelector('[data-role="sidebar-toggle"]'),
        sidePhp: root.querySelector('[data-role="side-php"]'),
        sideDb: root.querySelector('[data-role="side-db"]'),
        sideCache: root.querySelector('[data-role="side-cache"]'),
        sideMaho: root.querySelector('[data-role="side-maho"]'),
        themeBtn: root.querySelector('[data-role="theme-btn"]'),
        paletteOverlay: root.querySelector('[data-role="palette-overlay"]'),
        paletteInput: root.querySelector('[data-role="palette-input"]'),
        paletteList: root.querySelector('[data-role="palette-list"]'),
    };

    refs.nav.innerHTML = '<div class="mmdb-nav-group">Inspectors</div>' + SECTIONS.map((section) =>
        '<button type="button" class="mmdb-nav-item" data-section="' + section.id + '" title="' + esc(section.label) + '">'
        + icon(section.icon)
        + '<span class="mmdb-nav-label">' + esc(section.label) + '</span>'
        + '<span class="mmdb-nav-count" data-count="' + section.id + '" hidden></span>'
        + '</button>'
    ).join('');

    const COUNT_FUNCTIONS = {
        overview: () => null,
        findings(profile) {
            const data = profile.findings || {};
            const items = Array.isArray(data.items) ? data.items : [];
            const count = data.count !== undefined ? Number(data.count) : items.length;
            const tone = items.some((item) => item.severity === 'error')
                ? 'error'
                : (items.some((item) => item.severity === 'warning') ? 'warn' : '');
            return { count, tone };
        },
        queries(profile) {
            const queries = profile.queries || {};
            return {
                count: Number(queries.count || 0),
                tone: Number(queries.repeated_groups_total || (Array.isArray(queries.repeated_groups) ? queries.repeated_groups.length : 0)) > 0 ? 'warn' : '',
            };
        },
        timeline(profile) {
            const timeline = profile.timeline || {};
            return { count: Number(timeline.blocks_total ?? (Array.isArray(timeline.blocks) ? timeline.blocks.length : 0)), tone: '' };
        },
        layout(profile) {
            const layout = profile.layout || {};
            return { count: Number(layout.block_count ?? 0), tone: Number(Array.isArray(layout.warnings) ? layout.warnings.length : 0) > 0 ? 'warn' : '' };
        },
        models(profile) {
            return { count: Number((profile.models || {}).count || 0), tone: '' };
        },
        events(profile) {
            return { count: Number((profile.events || {}).count || 0), tone: '' };
        },
        cache(profile) {
            return { count: Number((profile.cache || {}).count || 0), tone: '' };
        },
        session(profile) {
            return { count: Number((profile.session || {}).count || 0), tone: '' };
        },
        logs(profile) {
            const logs = profile.logs || {};
            const exceptions = profile.exceptions || {};
            const items = Array.isArray(logs.items) ? logs.items : [];
            const hasError = Number(exceptions.count || 0) > 0 || items.some((item) => {
                const level = String(item.level || '').toUpperCase();
                return ['ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'].includes(level) || Number(item.level_value || 0) >= 400;
            });
            return { count: Number(logs.count || 0) + Number(exceptions.count || 0), tone: hasError ? 'error' : '' };
        },
        email(profile) {
            const emails = profile.emails || {};
            return { count: Number(emails.count ?? (Array.isArray(emails.items) ? emails.items.length : 0)), tone: '' };
        },
    };

    let drag = null;
    let suppressClick = false;

    root.addEventListener('click', (event) => {
        if (suppressClick) {
            event.preventDefault();
            event.stopPropagation();
            return;
        }

        const copyButton = event.target.closest('[data-copy]');
        if (copyButton) {
            const box = copyButton.closest('.mmdb-codebox');
            const code = box ? box.querySelector('pre') : null;
            if (code) {
                copyText(code.textContent || '', copyButton);
            }
            return;
        }

        if (event.target.closest('[data-role="side-profile"]')) {
            copyId();
            return;
        }

        const emailPreview = event.target.closest('[data-email-preview]');
        if (emailPreview) {
            toggleEmailPreview(emailPreview);
            return;
        }

        const historyButton = event.target.closest('[data-history-id]');
        if (historyButton) {
            const historyId = historyButton.getAttribute('data-history-id') || '';
            if (historyId && historyId !== state.currentId) {
                switchProfile(historyId);
            }
            return;
        }

        const toolButton = event.target.closest('[data-tool]');
        if (toolButton) {
            runDeveloperTool(toolButton.getAttribute('data-tool') || '');
            return;
        }

        const commandEl = event.target.closest('[data-command]');
        if (commandEl) {
            runCommand(commandEl.getAttribute('data-command') || '');
            return;
        }

        const gotoEl = event.target.closest('[data-goto]');
        if (gotoEl) {
            setSection(gotoEl.getAttribute('data-goto') || 'overview');
            return;
        }

        const sectionEl = event.target.closest('[data-section]');
        if (sectionEl) {
            const id = sectionEl.getAttribute('data-section') || 'overview';
            if (state.open) {
                setSection(id);
            } else {
                openWorkspace(id);
            }
            return;
        }

        const actionEl = event.target.closest('[data-action]');
        if (!actionEl) {
            return;
        }

        switch (actionEl.getAttribute('data-action')) {
            case 'open':
                openWorkspace(state.section);
                break;
            case 'close':
                closeWorkspace();
                break;
            case 'theme':
                toggleTheme();
                break;
            case 'palette':
                openPalette();
                break;
            case 'reload-page':
                reloadPage();
                break;
            case 'reload-profiles':
                loadProfiles(true);
                break;
            case 'reload-platform':
                loadPlatform(true);
                break;
            case 'history-reload':
                loadHistory(true);
                break;
            case 'history-clear':
                clearHistory();
                break;
            case 'toggle-sidebar':
                toggleSidebar();
                break;
            default:
                break;
        }
    });

    refs.profileSelect.addEventListener('change', () => {
        const id = refs.profileSelect.value;
        if (id && id !== state.currentId) {
            switchProfile(id);
        }
    });

    refs.paletteInput.addEventListener('input', () => {
        state.paletteIndex = 0;
        buildPalette(refs.paletteInput.value);
    });

    refs.paletteInput.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            event.stopPropagation();
            const count = state.paletteCommands.length;
            if (count === 0) {
                return;
            }
            state.paletteIndex = (state.paletteIndex + (event.key === 'ArrowDown' ? 1 : -1) + count) % count;
            refs.paletteList.querySelectorAll('.mmdb-palette-item').forEach((item, index) => {
                item.classList.toggle('active', index === state.paletteIndex);
            });
            const active = refs.paletteList.querySelector('.mmdb-palette-item.active');
            if (active) {
                active.scrollIntoView({ block: 'nearest' });
            }
        } else if (event.key === 'Enter') {
            event.preventDefault();
            event.stopPropagation();
            const command = state.paletteCommands[state.paletteIndex];
            if (command) {
                runCommand(command.id);
            }
        } else if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            closePalette();
        }
    });

    refs.paletteOverlay.addEventListener('click', (event) => {
        if (event.target === refs.paletteOverlay) {
            closePalette();
        }
    });

    window.addEventListener('keydown', (event) => {
        const key = String(event.key || '').toLowerCase();
        if ((event.metaKey || event.ctrlKey) && event.shiftKey && key === 'p') {
            event.preventDefault();
            if (!state.open) {
                openWorkspace(state.section);
            }
            if (state.paletteOpen) {
                closePalette();
            } else {
                openPalette();
            }
            return;
        }
        if (event.key === 'Escape') {
            if (state.paletteOpen) {
                event.preventDefault();
                closePalette();
            } else if (state.open) {
                event.preventDefault();
                closeWorkspace();
            }
        }
    });

    refs.launcher.addEventListener('pointerdown', (event) => {
        if (event.button !== 0 || state.open) {
            return;
        }
        drag = {
            pointerId: event.pointerId,
            x: event.clientX,
            y: event.clientY,
            rect: host.getBoundingClientRect(),
            moved: false,
        };
        window.addEventListener('pointermove', onPointerMove);
        window.addEventListener('pointerup', onPointerUp);
        window.addEventListener('pointercancel', onPointerUp);
    });

    function onPointerMove(event) {
        if (!drag || event.pointerId !== drag.pointerId) {
            return;
        }
        const dx = event.clientX - drag.x;
        const dy = event.clientY - drag.y;
        if (!drag.moved && Math.hypot(dx, dy) < 6) {
            return;
        }
        drag.moved = true;
        refs.launcher.classList.add('dragging');
        const pad = 8;
        const left = Math.max(pad, Math.min(window.innerWidth - drag.rect.width - pad, drag.rect.left + dx));
        const top = Math.max(pad, Math.min(window.innerHeight - drag.rect.height - pad, drag.rect.top + dy));
        host.style.left = left + 'px';
        host.style.right = 'auto';
        host.style.top = top + 'px';
        host.style.bottom = 'auto';
        event.preventDefault();
    }

    function onPointerUp(event) {
        if (!drag || event.pointerId !== drag.pointerId) {
            return;
        }
        const moved = drag.moved;
        drag = null;
        refs.launcher.classList.remove('dragging');
        window.removeEventListener('pointermove', onPointerMove);
        window.removeEventListener('pointerup', onPointerUp);
        window.removeEventListener('pointercancel', onPointerUp);
        if (!moved) {
            return;
        }
        suppressClick = true;
        window.setTimeout(() => {
            suppressClick = false;
        }, 0);
        const rect = host.getBoundingClientRect();
        const vertical = rect.top + rect.height / 2 < window.innerHeight / 2 ? 'top' : 'bottom';
        const horizontal = rect.left + rect.width / 2 < window.innerWidth / 2 ? 'left' : 'right';
        applyPlacement(vertical + '-' + horizontal, true);
    }

    function initialPlacement() {
        try {
            const saved = window.localStorage.getItem(PLACEMENT_KEY);
            if (saved && PLACEMENTS[saved]) {
                return saved;
            }
        } catch (error) {
        }
        return 'bottom-right';
    }

    function applyPlacement(place, persist) {
        const resolved = PLACEMENTS[place] ? place : 'bottom-right';
        const coords = PLACEMENTS[resolved];
        host.style.left = coords[0];
        host.style.right = coords[1];
        host.style.top = coords[2];
        host.style.bottom = coords[3];
        host.dataset.placement = resolved;
        root.dataset.dock = resolved.startsWith('top') ? 'top' : 'bottom';
        if (persist) {
            try {
                window.localStorage.setItem(PLACEMENT_KEY, resolved);
            } catch (error) {
            }
        }
    }

    function initialTheme() {
        try {
            const saved = window.localStorage.getItem('mmdb-theme');
            if (saved === 'light' || saved === 'dark') {
                return saved;
            }
        } catch (error) {
        }
        return window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    }

    function updateThemeButton() {
        if (!refs.themeBtn) {
            return;
        }
        refs.themeBtn.innerHTML = icon(state.theme === 'dark' ? 'sun' : 'moon');
        refs.themeBtn.title = state.theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme';
    }

    function toggleTheme() {
        state.theme = state.theme === 'dark' ? 'light' : 'dark';
        root.dataset.theme = state.theme;
        try {
            window.localStorage.setItem('mmdb-theme', state.theme);
        } catch (error) {
        }
        updateThemeButton();
    }

    function resetQuerySelection() {
        state.querySeq = 0;
        state.queryTab = 'overview';
    }

    function reloadPage() {
        try {
            window.sessionStorage.setItem('mmdb-reopen', JSON.stringify({
                section: state.section || 'overview',
                subTabs: state.subTabs && typeof state.subTabs === 'object' ? state.subTabs : {},
            }));
        } catch (error) {
        }
        window.location.reload();
    }

    function consumeReloadReopen() {
        try {
            const raw = window.sessionStorage.getItem('mmdb-reopen');
            if (!raw) {
                return null;
            }
            window.sessionStorage.removeItem('mmdb-reopen');
            const parsed = JSON.parse(raw);
            return parsed && typeof parsed === 'object' && !Array.isArray(parsed) ? parsed : null;
        } catch (error) {
            return null;
        }
    }

    function initialSidebarCollapsed() {
        try {
            return window.localStorage.getItem('mmdb-sidebar-collapsed') === '1';
        } catch (error) {
            return false;
        }
    }

    function initialHideCore() {
        try {
            const stored = window.localStorage.getItem('mmdb-hide-core');
            return stored === null ? true : stored === '1';
        } catch (error) {
            return true;
        }
    }

    function coreSwitch() {
        return '<label class="mmdb-core-switch" title="Hide records that originate from Maho core">'
            + '<input type="checkbox" data-role="hide-core"' + (state.hideCore ? ' checked' : '') + '>'
            + '<span>Hide core</span></label>';
    }

    function bindCoreSwitch(scope, apply) {
        const boxes = Array.from(scope.querySelectorAll('[data-role="hide-core"]'));
        boxes.forEach((box) => {
            box.addEventListener('change', () => {
                state.hideCore = box.checked;
                try {
                    window.localStorage.setItem('mmdb-hide-core', state.hideCore ? '1' : '0');
                } catch (error) {
                }
                boxes.forEach((el) => { el.checked = state.hideCore; });
                apply();
            });
        });
    }

    function applySidebarState() {
        root.dataset.sidebar = state.sidebarCollapsed ? 'collapsed' : 'expanded';
        if (!refs.sidebarToggle) return;
        refs.sidebarToggle.innerHTML = icon(state.sidebarCollapsed ? 'sidebarExpand' : 'sidebarCollapse');
        refs.sidebarToggle.title = state.sidebarCollapsed ? 'Expand sidebar' : 'Collapse sidebar';
        refs.sidebarToggle.setAttribute('aria-label', refs.sidebarToggle.title);
    }

    function toggleSidebar() {
        state.sidebarCollapsed = !state.sidebarCollapsed;
        try {
            window.localStorage.setItem('mmdb-sidebar-collapsed', state.sidebarCollapsed ? '1' : '0');
        } catch (error) {
        }
        applySidebarState();
    }

    function openWorkspace(section) {
        if (state.paletteOpen) {
            closePalette();
        }
        state.open = true;
        refs.launcher.hidden = true;
        refs.workspace.hidden = false;
        setSection(section || state.section || 'overview');
        updateProfileSelect();
        loadProfiles(true);
        window.setTimeout(() => {
            if (state.open) {
                refs.content.focus({ preventScroll: true });
            }
        }, 0);
    }

    function closeWorkspace() {
        if (!state.open) {
            return;
        }
        closePalette();
        state.open = false;
        refs.workspace.hidden = true;
        refs.launcher.hidden = false;
        refs.openBtn.focus({ preventScroll: true });
    }

    function sectionAvailable(id, profile) {
        if (!profile || id === 'overview' || id === 'route' || id === 'platform' || id === 'history') {
            return true;
        }
        const models = profile.models || {};
        const events = profile.events || {};
        const queries = profile.queries || {};
        const timeline = profile.timeline || {};
        const layout = profile.layout || {};
        const cache = profile.cache || {};
        const session = profile.session || {};
        const logs = profile.logs || {};
        const exceptions = profile.exceptions || {};
        const emails = profile.emails || {};
        const findings = profile.findings || {};
        switch (id) {
            case 'findings':
                return Number(findings.count ?? (Array.isArray(findings.items) ? findings.items.length : 0)) > 0;
            case 'queries':
                return Number(queries.count ?? (Array.isArray(queries.items) ? queries.items.length : 0)) > 0;
            case 'events':
                return Number(events.count ?? 0) > 0;
            case 'timeline':
                return Number(timeline.blocks_total ?? (Array.isArray(timeline.blocks) ? timeline.blocks.length : 0))
                    + Number(timeline.timers_total ?? (Array.isArray(timeline.timers) ? timeline.timers.length : 0)) > 0;
            case 'layout':
                return Number(layout.block_count ?? (Array.isArray(layout.blocks) ? layout.blocks.length : 0))
                    + (Array.isArray(layout.xml_files) ? layout.xml_files.length : 0)
                    + (Array.isArray(layout.handles) ? layout.handles.length : 0) > 0;
            case 'models':
                return Number(models.count ?? 0) > 0;
            case 'cache':
                return Number(cache.count ?? 0) > 0;
            case 'session':
                return Number(session.count ?? 0) > 0;
            case 'logs':
                return Number(logs.count ?? 0) + Number(exceptions.count ?? 0) > 0;
            case 'email':
                return Number(emails.count ?? (Array.isArray(emails.items) ? emails.items.length : 0)) > 0;
            default:
                return true;
        }
    }

    function sectionDef(id) {
        return SECTIONS.find((section) => section.id === id) || SECTIONS[0];
    }

    function setSection(id) {
        let section = sectionDef(id);
        if (state.profile && !sectionAvailable(section.id, state.profile)) {
            section = SECTIONS[0];
        }
        state.section = section.id;
        updateSidebar();
        updateTopbar();
        renderContent();
        refs.content.scrollTop = 0;
    }

    async function fetchJson(url) {
        const response = await fetch(url, {
            method: 'GET',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { Accept: 'application/json' },
        });
        if (!response.ok) {
            const error = new Error('HTTP ' + response.status);
            error.status = response.status;
            throw error;
        }
        return response.json();
    }

    async function loadInitialProfile() {
        updateLauncher();
        updateTopbar();
        updateSidebar();
        updateProfileSelect();
        try {
            const data = await fetchJson(config.profileUrl);
            state.profile = data;
            state.currentId = data.id || config.profileId || state.currentId;
            state.error = null;
            resetQuerySelection();
        } catch (error) {
            state.error = 'This request profile is no longer available.';
        }
        refreshProfileViews();
    }

    function refreshProfileViews() {
        if (state.profile && !sectionAvailable(state.section, state.profile)) {
            state.section = 'overview';
        }
        updateLauncher();
        updateTopbar();
        updateSidebar();
        updateProfileSelect();
        if (state.open) {
            renderContent();
        }
    }

    async function loadProfiles(force) {
        if (!config.profilesUrl) {
            return;
        }
        if (state.profilesLoading) {
            if (force) {
                state.profilesReloadPending = true;
            }
            return;
        }
        if (state.profilesLoaded && !force) {
            return;
        }
        state.profilesLoading = true;
        if (!state.profilesLoaded) {
            updateProfileSelect();
        }
        try {
            const data = await fetchJson(config.profilesUrl);
            state.profiles = Array.isArray(data.profiles) ? data.profiles : [];
            state.profilesLoaded = true;
            state.profilesError = null;
        } catch (error) {
            if (!state.profilesLoaded) {
                state.profilesError = 'Recent requests unavailable.';
            }
        } finally {
            state.profilesLoading = false;
            updateProfileSelect();
            if (state.profilesReloadPending) {
                state.profilesReloadPending = false;
                loadProfiles(true);
            }
        }
    }

    async function switchProfile(id) {
        if (!id || id === state.currentId || state.loading) {
            return;
        }
        state.loading = true;
        state.error = null;
        updateProfileSelect();
        try {
            const data = await fetchJson(profileUrlFor(id));
            state.profile = data;
            state.currentId = data.id || id;
            state.error = null;
            resetQuerySelection();
        } catch (error) {
            state.error = error && error.status === 404
                ? 'Selected profile is no longer retained.'
                : 'Could not load the selected profile.';
        } finally {
            state.loading = false;
            refreshProfileViews();
        }
    }

    async function reloadCurrentProfile() {
        if (!state.currentId || state.loading) {
            return;
        }
        state.loading = true;
        updateProfileSelect();
        try {
            const data = await fetchJson(profileUrlFor(state.currentId));
            state.profile = data;
            state.currentId = data.id || state.currentId;
            state.error = null;
            resetQuerySelection();
        } catch (error) {
            state.error = 'Profile is no longer available.';
        } finally {
            state.loading = false;
            refreshProfileViews();
        }
    }

    function profileUrlFor(id) {
        if (config.profileBaseUrl && id) {
            return config.profileBaseUrl + encodeURIComponent(id) + '/';
        }
        return config.profileUrl;
    }

    function formatClock(iso) {
        if (!iso) {
            return '';
        }
        const date = new Date(iso);
        if (Number.isNaN(date.getTime())) {
            return '';
        }
        return date.toLocaleTimeString([], { hour12: false, hour: '2-digit', minute: '2-digit', second: '2-digit' });
    }

    function formatCaptured(iso) {
        if (!iso) {
            return '';
        }
        const date = new Date(iso);
        if (Number.isNaN(date.getTime())) {
            return String(iso);
        }
        return date.toISOString().slice(0, 19).replace('T', ' ') + ' UTC';
    }

    function profileOptionLabel(profile) {
        const parts = [];
        if (profile.captured_at) {
            const clock = formatClock(profile.captured_at);
            if (clock) {
                parts.push(clock);
            }
        }
        parts.push(String(profile.method || 'GET').toUpperCase());
        parts.push(String(profile.path || '/'));
        if (profile.status_code) {
            parts.push(String(profile.status_code));
        }
        if (profile.duration_ms !== undefined && profile.duration_ms !== null) {
            parts.push(Math.round(Number(profile.duration_ms)) + ' ms');
        }
        if (profile.queries !== undefined && profile.queries !== null) {
            parts.push(Number(profile.queries) + ' q');
        }
        return parts.join(' ');
    }

    function updateProfileSelect() {
        const select = refs.profileSelect;
        if (!select) {
            return;
        }
        const list = state.profiles.slice();
        if (state.currentId && state.profile && !list.some((profile) => profile.id === state.currentId)) {
            const request = state.profile.request || {};
            const meta = state.profile.meta || {};
            const queries = state.profile.queries || {};
            list.unshift({
                id: state.currentId,
                captured_at: state.profile.captured_at,
                method: request.method,
                path: request.path,
                status_code: request.status_code,
                duration_ms: meta.duration_ms,
                queries: queries.count,
            });
        }
        select.innerHTML = '';
        if (list.length === 0) {
            const option = document.createElement('option');
            option.value = '';
            option.textContent = (!state.profile && !state.profilesLoaded)
                ? 'Loading requests...'
                : (state.profilesError || 'No recent requests');
            select.appendChild(option);
            select.disabled = true;
            return;
        }
        for (const profile of list) {
            const option = document.createElement('option');
            option.value = profile.id;
            option.textContent = profileOptionLabel(profile);
            if (profile.id === state.currentId) {
                option.selected = true;
            }
            select.appendChild(option);
        }
        if (state.currentId) {
            select.value = state.currentId;
        }
        select.disabled = !state.open || state.loading || (state.profilesLoading && !state.profilesLoaded);
        const selectedOption = select.options[select.selectedIndex];
        select.title = selectedOption ? selectedOption.textContent : 'Switch request';
    }

    function updateLauncher() {
        const profile = state.profile;
        if (!profile) {
            refs.duration.textContent = '?';
            refs.memory.textContent = '?';
            refs.memory.title = 'Peak memory usage';
            if (refs.memoryBtn) refs.memoryBtn.title = 'Peak memory usage';
            refs.queries.textContent = '?';
            refs.cache.textContent = '?';
            refs.errors.textContent = '?';
            refs.status.classList.add('error');
            refs.status.classList.remove('warn');
            return;
        }
        const meta = profile.meta || {};
        const queries = profile.queries || {};
        const cache = profile.cache || {};
        const findingsData = profile.findings || {};
        const items = Array.isArray(findingsData.items) ? findingsData.items : [];
        const errors = items.filter((item) => item.severity === 'error').length;
        const warnings = items.filter((item) => item.severity === 'warning').length;
        const reads = Number(cache.reads || 0);
        refs.duration.textContent = fmtMs(meta.duration_ms);
        const peakMemory = fmtBytes(meta.peak_memory_bytes);
        const memoryTitle = 'Peak memory ' + peakMemory
            + (meta.memory_bytes !== undefined && meta.memory_bytes !== null ? ' / current ' + fmtBytes(meta.memory_bytes) : '')
            + ' - open overview';
        refs.memory.textContent = peakMemory;
        refs.memory.title = memoryTitle;
        if (refs.memoryBtn) refs.memoryBtn.title = memoryTitle;
        refs.queries.textContent = String(queries.count ?? 0);
        refs.cache.textContent = reads > 0
            ? String(cache.hits ?? 0) + '/' + reads
            : String(cache.count ?? 0);
        refs.errors.textContent = String(errors);
        refs.status.classList.toggle('error', errors > 0);
        refs.status.classList.toggle('warn', errors === 0 && warnings > 0);
    }

    function updateTopbar() {
        const section = sectionDef(state.section);
        refs.sectionTitle.textContent = section.label;
        const profile = state.profile;
        if (!profile) {
            refs.requestLine.textContent = state.error ? 'Profile unavailable' : 'Loading profile';
            refs.routeStatus.textContent = '...';
            refs.routeMethod.textContent = '';
            refs.routeLabel.textContent = '';
            refs.routeSub.textContent = '';
            return;
        }
        const request = profile.request || {};
        const meta = profile.meta || {};
        const requestLabel = [request.method || '', request.path || ''].filter(Boolean).join(' ');
        const parts = [
            requestLabel,
            request.status_code ? String(request.status_code) : '',
            fmtMs(meta.duration_ms) + ' ms',
            'profile ' + shortId(state.currentId),
        ].filter((part) => part !== '');
        refs.requestLine.textContent = parts.join(' - ');
        updateRouteChip(request);
    }

    function updateRouteChip(request) {
        const status = Number(request.status_code || 0);
        const statusTone = status >= 500 ? 'server' : (status >= 400 ? 'client' : (status >= 300 ? 'redirect' : 'ok'));
        refs.routeStatus.textContent = status || '---';
        refs.routeStatus.classList.remove('ok', 'redirect', 'client', 'server');
        refs.routeStatus.classList.add(statusTone);
        refs.routeMethod.textContent = String(request.method || 'HTTP');
        const reference = request.controller_reference
            || [request.controller_module || request.module || '', request.controller || '', request.action || ''].filter(Boolean).join(' / ');
        refs.routeLabel.textContent = String(request.route_name || request.full_action_name || request.path || 'Route');
        refs.routeSub.textContent = String(reference || 'no controller');
        refs.routeBtn.title = [
            String(request.method || '') + ' ' + String(request.original_path || request.path || ''),
            request.original_path && request.path && request.original_path !== request.path
                ? 'rewritten to ' + String(request.path)
                : '',
            reference,
            request.route_name ? 'route ' + String(request.route_name) : '',
            status ? 'status ' + String(status) : '',
        ].filter(Boolean).join(' / ');
    }

    function updateSidebar() {
        const profile = state.profile;
        for (const section of SECTIONS) {
            const button = refs.nav.querySelector('[data-section="' + section.id + '"]');
            if (!button) {
                continue;
            }
            const available = !profile || sectionAvailable(section.id, profile);
            button.hidden = !available;
            const active = available && section.id === state.section;
            button.classList.toggle('active', active);
            if (active) {
                button.setAttribute('aria-current', 'page');
            } else {
                button.removeAttribute('aria-current');
            }
            const countEl = button.querySelector('.mmdb-nav-count');
            if (!countEl) {
                continue;
            }
            const countFn = COUNT_FUNCTIONS[section.id];
            const result = profile && countFn ? countFn(profile) : null;
            countEl.classList.remove('warn', 'error');
            if (!result || !result.count) {
                countEl.hidden = true;
                countEl.textContent = '';
            } else {
                countEl.hidden = false;
                countEl.textContent = String(result.count);
                if (result.tone === 'warn') {
                    countEl.classList.add('warn');
                } else if (result.tone === 'error') {
                    countEl.classList.add('error');
                }
            }
        }
        if (profile) {
            const meta = profile.meta || {};
            refs.sideProfile.textContent = shortId(state.currentId);
            refs.sideProfile.title = state.currentId + ' (click to copy)';
            refs.sidePhp.textContent = String(meta.php_version || '');
            refs.sideDb.textContent = String(meta.db_backend || '');
            refs.sideCache.textContent = String(meta.cache_backend || '');
            refs.sideMaho.textContent = String(meta.maho_version || '')
                + (meta.maho_build ? ' (' + meta.maho_build + ')' : '');
        } else {
            refs.sideProfile.textContent = '';
            refs.sideProfile.title = '';
            refs.sidePhp.textContent = '';
            refs.sideDb.textContent = '';
            refs.sideCache.textContent = '';
            refs.sideMaho.textContent = '';
        }
    }

    function renderContent() {
        const content = refs.content;
        if (!state.profile) {
            content.classList.remove('mmdb-content--queries');
            content.innerHTML = state.error
                ? '<div class="mmdb-alert">' + esc(state.error) + '</div>'
                : '<div class="mmdb-empty">Loading profile...</div>';
            return;
        }
        content.classList.toggle('mmdb-content--queries', state.section === 'queries');
        const renderers = {
            overview: renderOverview,
            route: renderRoute,
            history: renderHistory,
            findings: renderFindings,
            models: renderModels,
            events: renderEvents,
            platform: renderPlatform,
            queries: renderQueries,
            timeline: renderTimeline,
            layout: renderLayout,
            cache: renderCache,
            session: renderSession,
            logs: renderLogs,
            email: renderEmail,
        };
        let html = '';
        if (state.error) {
            html += '<div class="mmdb-alert">' + esc(state.error) + '</div>';
        }
        try {
            html += (renderers[state.section] || renderOverview)(state.profile);
        } catch (error) {
            html += '<div class="mmdb-alert">Could not render this inspector.</div>';
        }
        content.innerHTML = html;
        if (state.section === 'queries') {
            initQueries(content, state.profile);
        }
        if (state.section === 'timeline') {
            initTimeline(content, state.profile);
        }
        initSubTabs(content);
        if (state.section === 'cache') {
            initCache(content);
        }
        if (state.section === 'events') {
            initEvents(content);
        }
        if (state.section === 'layout') {
            initLayout(content, state.profile);
        }
        if (state.section === 'models') {
            initModels(content);
        }
        if (state.section === 'findings') {
            initFindings(content);
        }
        if (state.section === 'history') {
            initHistory(content);
        }
    }

    function subtabs(group, tabs) {
        return '<div class="mmdb-subtabs" data-subtab-group="' + esc(group) + '">'
            + '<div class="mmdb-subtabs-nav" role="tablist">'
            + tabs.map((tab, index) => '<button type="button" role="tab" class="mmdb-subtab' + (index === 0 ? ' active' : '')
                + '" data-subtab="' + esc(tab.id) + '" aria-selected="' + (index === 0 ? 'true' : 'false') + '">'
                + esc(tab.label) + (tab.badge !== undefined && tab.badge !== null ? ' <span class="mmdb-subtab-badge">' + esc(tab.badge) + '</span>' : '')
                + '</button>').join('')
            + '</div><div class="mmdb-subtab-panels">'
            + tabs.map((tab, index) => '<section class="mmdb-subtab-panel" role="tabpanel" data-subtab-panel="' + esc(tab.id) + '"' + (index === 0 ? '' : ' hidden') + '>'
                + tab.content + '</section>').join('')
            + '</div></div>';
    }

    function initSubTabs(content) {
        content.querySelectorAll('.mmdb-subtabs').forEach((group) => {
            const key = group.getAttribute('data-subtab-group') || '';
            const buttons = Array.from(group.querySelectorAll('[data-subtab]'));
            const panels = Array.from(group.querySelectorAll('[data-subtab-panel]'));
            if (!buttons.length) return;
            const activate = (id) => {
                buttons.forEach((button) => {
                    const active = button.getAttribute('data-subtab') === id;
                    button.classList.toggle('active', active);
                    button.setAttribute('aria-selected', active ? 'true' : 'false');
                });
                panels.forEach((panel) => {
                    panel.hidden = panel.getAttribute('data-subtab-panel') !== id;
                });
                state.subTabs[key] = id;
            };
            buttons.forEach((button) => button.addEventListener('click', () => activate(button.getAttribute('data-subtab') || '')));
            const saved = state.subTabs[key];
            const initial = saved && buttons.some((button) => button.getAttribute('data-subtab') === saved)
                ? saved : (buttons[0].getAttribute('data-subtab') || '');
            activate(initial);
        });
    }

    function renderOverview(profile) {
        const meta = profile.meta || {};
        const request = profile.request || {};
        const queries = profile.queries || {};
        const cache = profile.cache || {};
        const layout = profile.layout || {};
        const findingsData = profile.findings || {};
        const findings = Array.isArray(findingsData.items) ? findingsData.items : [];
        const blockCount = Number(layout.block_count ?? (Array.isArray(layout.blocks) ? layout.blocks.length : 0));
        const handles = Array.isArray(layout.handles) ? layout.handles : [];
        const reads = Number(cache.reads || 0);

        let html = '<h3>Summary</h3><div class="mmdb-cards">'
            + card('Duration', fmtMs(meta.duration_ms) + ' ms', [request.method, request.path].filter(Boolean).join(' '))
            + card('Memory', fmtBytes(meta.memory_bytes), 'peak ' + fmtBytes(meta.peak_memory_bytes))
            + card('Queries', String(queries.count ?? 0), fmtMs(queries.total_duration_ms) + ' ms')
            + card(
                'Cache',
                reads > 0 ? String(cache.hits ?? 0) + ' hit / ' + String(cache.misses ?? 0) + ' miss' : String(cache.count ?? 0) + ' ops',
                reads > 0 ? Math.round(Number(cache.miss_rate || 0) * 100) + '% miss' : (cache.source === 'profiler_timers' ? 'Profiler timers' : '')
            )
            + card('Blocks', String(blockCount), String(handles.length) + ' handles')
            + card('Findings', String(findingsData.count ?? findings.length), findings.length ? String(findings[0].severity || 'info') + ' first' : 'all clear')
            + '</div>';

        const omitted = meta.omitted || {};
        const omittedTotal = Object.keys(omitted).reduce((total, key) => total + (Number(omitted[key]) || 0), 0);
        if (omittedTotal > 0) {
            html += '<div class="mmdb-item soft"><div class="mmdb-item-head">' + badge('capture truncated', 'warn')
                + ' ' + esc(omittedTotal) + ' records omitted</div><div class="mmdb-callsite">'
                + esc(JSON.stringify(omitted)) + '</div></div>';
        }

        html += '<h3>Top findings</h3>';
        if (findings.length === 0) {
            html += '<div class="mmdb-empty">No findings for this request.</div>';
        } else {
            html += findings.slice(0, 4).map(findingCard).join('');
            const totalFindings = Number(findingsData.count ?? findings.length);
            if (totalFindings > 4) {
                html += '<button type="button" class="mmdb-link-btn" data-goto="findings">Open all '
                    + esc(totalFindings) + ' findings ' + icon('arrowRight') + '</button>';
            }
        }

        html += '<h3>Request</h3><dl class="mmdb-kv">'
            + kv('Method / path', String(request.method || '') + ' ' + String(request.path || ''))
            + kv('Route', String(request.route_name || '') + ' (' + String(request.full_action_name || '') + ')')
            + kv('Controller', request.controller_reference || String(request.module || '') + ' / ' + String(request.controller || '') + ' / ' + String(request.action || ''))
            + kv('Original path', request.original_path || '')
            + kv('Rewritten path', request.path || '')
            + kv('Area', String(request.area || '') + (request.ajax ? ' / ajax' : '') + (request.redirect ? ' / redirect' : ''))
            + kv('Store', String(request.store_id ?? '') + ' / ' + String(request.store_code || '') + ' / ' + String(request.store_name || ''))
            + kv('Website / group', String(request.website_id ?? '') + ' / ' + String(request.website_code || '') + ' / ' + String(request.website_name || '')
                + ' / ' + String(request.group_id ?? '') + ' ' + String(request.group_name || ''))
            + kv('Design', String(request.design_package || '') + ' / ' + String(request.design_theme || ''))
            + kv('Status', String(request.status_code ?? 0) + ' ' + String(request.content_type || ''))
            + kv('Locale', request.locale || '')
            + kv('User', userLabel(request.user))
            + kv('Client IP', request.client_ip || '')
            + kv('HTTPS', request.https ? 'yes' : 'no')
            + kv('Referer', request.referer || '')
            + kv('User agent', request.user_agent || '')
            + kv('Captured', formatCaptured(profile.captured_at) + ' (' + String(profile.id || '') + ')')
            + kv('Runtime', 'PHP ' + String(meta.php_version || '') + ' / Maho ' + String(meta.maho_version || '')
                + (meta.maho_build ? ' (build ' + String(meta.maho_build) + ')' : ''))
            + '</dl>'
            + '<details><summary>Request parameters</summary>'
            + codeBox(prettyJson(request.params || {}), 'Params')
            + '</details>';
        return html;
    }

    function renderRoute(profile) {
        const request = profile.request || {};
        const meta = profile.meta || {};
        const queries = profile.queries || {};
        const status = Number(request.status_code || 0);
        const statusTone = status >= 500 ? 'server' : (status >= 400 ? 'client' : (status >= 300 ? 'redirect' : 'ok'));
        const reference = request.controller_reference
            || [request.controller_module || request.module || '', request.controller || '', request.action || '']
                .filter(Boolean).join(' / ');
        const queryParams = request.query_params && typeof request.query_params === 'object' ? request.query_params : {};
        const postParams = request.post_params && typeof request.post_params === 'object' ? request.post_params : {};
        const requestHeaders = request.request_headers && typeof request.request_headers === 'object' ? request.request_headers : {};
        const responseHeaders = request.response_headers && typeof request.response_headers === 'object' ? request.response_headers : {};
        const flags = [request.ajax ? 'AJAX' : '', request.redirect ? 'redirect' : '', request.https ? 'HTTPS' : 'HTTP']
            .filter(Boolean).join(' / ');

        let html = '<h3>Controller and route</h3>'
            + '<div class="mmdb-route-hero"><div class="mmdb-route-hero-main">'
            + badge(String(status || 'n/a'), statusTone === 'ok' ? 'ok' : (statusTone === 'redirect' ? 'accent' : (statusTone === 'client' ? 'warn' : 'error')))
            + '<div><div class="mmdb-route-hero-title">' + esc(request.route_name || request.full_action_name || 'No route') + '</div>'
            + '<div class="mmdb-route-hero-sub">' + esc(reference || 'No controller captured') + '</div></div></div>'
            + '<div class="mmdb-route-hero-meta">' + badge(String(request.method || 'HTTP')) + badge(fmtMs(meta.duration_ms) + ' ms') + badge(fmtBytes(meta.peak_memory_bytes)) + '</div>'
            + '</div>';

        html += '<div class="mmdb-cards">'
            + card('HTTP status', String(status || 'n/a'), request.content_type || '')
            + card('Route', request.route_name || 'n/a', request.full_action_name || '')
            + card('Controller', request.controller_class || 'n/a', request.controller_method || '')
            + card('Timing', fmtMs(meta.duration_ms) + ' ms', 'SQL ' + fmtMs(queries.total_duration_ms) + ' ms')
            + '</div>';

        html += '<h3>Route details</h3><dl class="mmdb-kv">'
            + kv('Request method', request.method || '')
            + kv('Route name', request.route_name || '')
            + kv('Full action name', request.full_action_name || '')
            + kv('Module', request.module || '')
            + kv('Controller module', request.controller_module || '')
            + kv('Controller', request.controller || '')
            + kv('Action', request.action || '')
            + kv('Controller class', request.controller_class || '')
            + kv('Action method', request.controller_method || '')
            + kv('Reference', reference)
            + kv('Original path', request.original_path || '')
            + kv('Rewritten path', request.path || '')
            + kv('Request URI', request.uri || '')
            + kv('Area / protocol', String(request.area || '') + ' / ' + flags)
            + kv('Store', String(request.store_id ?? '') + ' / ' + String(request.store_code || '') + ' / ' + String(request.store_name || ''))
            + kv('Website', String(request.website_id ?? '') + ' / ' + String(request.website_code || '') + ' / ' + String(request.website_name || ''))
            + kv('Store group', String(request.group_id ?? '') + ' / ' + String(request.group_name || ''))
            + kv('Root category', request.root_category_id !== null && request.root_category_id !== undefined ? String(request.root_category_id) : 'n/a')
            + kv('Design', String(request.design_package || '') + ' / ' + String(request.design_theme || ''))
            + kv('Status', String(status || 0) + ' ' + String(request.content_type || ''))
            + kv('Locale', request.locale || '')
            + kv('User', userLabel(request.user))
            + kv('Client IP', request.client_ip || '')
            + kv('Referer', request.referer || '')
            + kv('User agent', request.user_agent || '')
            + '</dl>';

        const sessionCount = Number((profile.session || {}).count || 0);
        if (sessionCount > 0) {
            html += '<div class="mmdb-detail-actions"><button type="button" class="mmdb-link-btn" data-goto="session">Open Session ('
                + esc(sessionCount) + ') ' + icon('arrowRight') + '</button></div>';
        }

        html += '<h3>Request parameters</h3>'
            + '<details open><summary>Query parameters (' + Object.keys(queryParams).length + ')</summary>'
            + codeBox(prettyJson(queryParams), 'Query') + '</details>'
            + '<details><summary>POST parameters (' + Object.keys(postParams).length + ')</summary>'
            + codeBox(prettyJson(postParams), 'POST') + '</details>'
            + '<details><summary>All request parameters</summary>'
            + codeBox(prettyJson(request.params || {}), 'Params') + '</details>';

        html += '<h3>Headers</h3>'
            + '<details><summary>Request headers (' + Object.keys(requestHeaders).length + ')</summary>'
            + codeBox(prettyJson(requestHeaders), 'Request headers') + '</details>'
            + '<details><summary>Response headers (' + Object.keys(responseHeaders).length + ')</summary>'
            + codeBox(prettyJson(responseHeaders), 'Response headers') + '</details>';
        return html;
    }

    function renderFindings(profile) {
        const data = profile.findings || {};
        const items = Array.isArray(data.items) ? data.items : [];
        const total = Number(data.count ?? items.length);
        const omitted = Number(data.omitted || 0);
        if (items.length === 0) {
            return '<div class="mmdb-empty">No findings for this request. Findings appear for repeated/slow queries, slow requests, slow uncached template blocks, cache misses, exceptions, error logs and layout warnings.</div>';
        }
        let html = '<h3>Findings (' + total + ')</h3>';
        if (omitted > 0) {
            html += noteBox('Showing ' + items.length + ' of ' + total + ' findings; ' + omitted + ' omitted at capture time.');
        }
        html += '<div class="mmdb-toolbar-inline">' + coreSwitch()
            + '<span class="mmdb-muted">Hide findings originating from core code</span>'
            + '<span class="mmdb-toolbar-meta" data-role="findings-filter-count"></span></div>'
            + '<div data-role="findings-list">' + items.map(findingCard).join('') + '</div>'
            + '<div data-role="findings-empty" hidden><div class="mmdb-empty">No findings match the current Hide core filter.</div></div>';
        return html;
    }

    function initFindings(content) {
        const cards = Array.from(content.querySelectorAll('[data-finding-core]'));
        const countEl = content.querySelector('[data-role="findings-filter-count"]');
        const emptyEl = content.querySelector('[data-role="findings-empty"]');
        const apply = () => {
            let shown = 0;
            cards.forEach((card) => {
                card.hidden = state.hideCore && card.getAttribute('data-finding-core') === '1';
                if (!card.hidden) shown++;
            });
            if (countEl) countEl.textContent = shown + ' / ' + cards.length + ' findings shown';
            if (emptyEl) emptyEl.hidden = shown > 0 || cards.length === 0;
        };
        bindCoreSwitch(content, apply);
        apply();
    }

    function findingCard(finding) {
        const severity = ['error', 'warning', 'info'].includes(finding.severity) ? finding.severity : 'info';
        const tone = severity === 'error' ? 'error' : (severity === 'warning' ? 'warn' : 'accent');
        const goto = findingGoto(finding.id || '');
        let html = '<article class="mmdb-finding ' + severity + '" data-finding-core="' + (finding.core ? '1' : '0') + '">'
            + '<div class="title">' + esc(finding.title || finding.id || 'Finding')
            + ' ' + badge(finding.id || '', tone) + '</div>'
            + '<div class="message">' + esc(finding.message || '') + '</div>';
        if (finding.next_check) {
            html += '<div class="next">Next check: ' + esc(finding.next_check) + '</div>';
        }
        if (finding.evidence) {
            html += '<details><summary>Evidence</summary>' + codeBox(prettyJson(finding.evidence), 'Evidence') + '</details>';
        }
        if (goto) {
            html += '<div class="mmdb-finding-actions"><button type="button" class="mmdb-link-btn" data-goto="'
                + esc(goto) + '">Open ' + esc(sectionDef(goto).label) + ' ' + icon('arrowRight') + '</button></div>';
        }
        html += '</article>';
        return html;
    }

    function findingGoto(id) {
        const map = {
            repeated_query: 'queries',
            n_plus_one_candidate: 'queries',
            slow_query: 'queries',
            slow_request: 'timeline',
            slow_uncached_block: 'layout',
            high_cache_miss_rate: 'cache',
            exception: 'logs',
            error_logs: 'logs',
            layout_warnings: 'layout',
        };
        return map[id] || '';
    }

    function renderQueries(profile) {
        const meta = profile.meta || {};
        const threshold = Number(meta.slow_query_ms) || 100;
        return '<div class="mmdb-query-layout">'
            + '<section class="mmdb-pane mmdb-query-list-pane">'
            + '<div class="mmdb-pane-head">'
            + '<div class="mmdb-query-summary"><strong data-role="q-total"></strong><span data-role="q-time"></span></div>'
            + '<div class="mmdb-query-controls">'
            + '<input class="mmdb-input" data-role="q-search" type="search" placeholder="Search SQL, bindings or source" aria-label="Search queries">'
            + '<select data-role="q-filter" aria-label="Filter queries">'
            + '<option value="all">All queries</option>'
            + '<option value="read">Read only</option>'
            + '<option value="write">Write only</option>'
            + '<option value="repeated">Repeated shapes</option>'
            + '<option value="slow">Slow (&gt;= ' + esc(threshold) + ' ms)</option>'
            + '<option value="error">With error</option>'
            + '</select>'
            + '<select data-role="q-sort" aria-label="Sort queries">'
            + '<option value="execution">Execution order</option>'
            + '<option value="duration">Duration desc</option>'
            + '</select>'
            + coreSwitch()
            + '</div>'
            + '<div class="mmdb-toolbar-meta" data-role="q-meta"></div>'
            + '</div>'
            + '<div class="mmdb-query-list" data-role="q-list"></div>'
            + '</section>'
            + '<section class="mmdb-pane mmdb-query-detail-pane" data-role="q-detail"></section>'
            + '</div>';
    }

    function initQueries(content, profile) {
        const queries = profile.queries || {};
        const items = Array.isArray(queries.items) ? queries.items : [];
        const groups = Array.isArray(queries.repeated_groups) ? queries.repeated_groups : [];
        const total = Number(queries.count ?? items.length);
        const omitted = Number(queries.omitted || 0);
        const threshold = Number((profile.meta || {}).slow_query_ms) || 100;
        const profileId = state.currentId;
        const searchEl = content.querySelector('[data-role="q-search"]');
        const filterEl = content.querySelector('[data-role="q-filter"]');
        const sortEl = content.querySelector('[data-role="q-sort"]');
        const totalEl = content.querySelector('[data-role="q-total"]');
        const timeEl = content.querySelector('[data-role="q-time"]');
        const metaEl = content.querySelector('[data-role="q-meta"]');
        const listEl = content.querySelector('[data-role="q-list"]');
        const detailEl = content.querySelector('[data-role="q-detail"]');
        if (!searchEl || !filterEl || !sortEl || !totalEl || !timeEl || !metaEl || !listEl || !detailEl) {
            return;
        }

        const groupByShape = new Map(groups.map((group) => [group.shape, group]));
        const shapes = new Set(groups.map((group) => group.shape));
        let visible = [];
        totalEl.textContent = total + ' queries';
        timeEl.textContent = fmtMs(queries.total_duration_ms) + ' ms total';

        const drawList = () => {
            const term = String(searchEl.value || '').trim().toLowerCase();
            const filter = filterEl.value;
            const sort = sortEl.value;
            visible = items.filter((item) => {
                const type = queryType(item.sql || '');
                if (filter === 'read' && type !== 'read') return false;
                if (filter === 'write' && type !== 'write') return false;
                if (filter === 'error' && !item.error) return false;
                if (filter === 'slow' && Number(item.duration_ms || 0) < threshold) return false;
                if (filter === 'repeated' && !shapes.has(item.sql_shape)) return false;
                if (state.hideCore && item.core) return false;
                if (term) {
                    const haystack = [
                        item.sql || '',
                        item.sql_shape || '',
                        prettyJson(item.bindings || []),
                        callsite(item.callsite),
                    ].join(' ').toLowerCase();
                    if (!haystack.includes(term)) return false;
                }
                return true;
            });
            if (sort === 'duration') {
                visible = visible.slice().sort((a, b) => Number(b.duration_ms || 0) - Number(a.duration_ms || 0));
            }
            if (!visible.some((item) => Number(item.seq) === Number(state.querySeq))) {
                state.querySeq = visible.length ? Number(visible[0].seq) : 0;
            }
            metaEl.textContent = visible.length + ' shown / ' + total + ' total'
                + (omitted ? ', ' + omitted + ' omitted at capture' : '');
            listEl.innerHTML = visible.length === 0
                ? '<div class="mmdb-empty">No queries match the current filter.</div>'
                : visible.map((item) => queryRow(item, shapes.has(item.sql_shape), Number(item.seq) === Number(state.querySeq), threshold)).join('');
            renderDetail();
        };

        const requestExplain = (item) => {
            const seq = Number(item.seq);
            const key = profileId + ':' + seq;
            if (explainCache.has(key)) {
                return;
            }
            explainCache.set(key, { loading: true });
            const url = (config.explainBaseUrl || '') + encodeURIComponent(profileId) + '/' + seq + '/';
            fetch(url, {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json' },
            })
                .then(async (response) => {
                    let data = null;
                    try {
                        data = await response.json();
                    } catch (error) {
                    }
                    if (!response.ok) {
                        throw new Error(data && data.error ? String(data.error) : 'EXPLAIN failed with HTTP ' + response.status);
                    }
                    return data;
                })
                .then((result) => {
                    explainCache.set(key, { result });
                })
                .catch((error) => {
                    explainCache.set(key, { error: String(error && error.message ? error.message : error) });
                })
                .finally(() => {
                    if (state.open && state.section === 'queries' && state.currentId === profileId
                        && Number(state.querySeq) === seq && state.queryTab === 'explain') {
                        renderDetail();
                    }
                });
        };

        const requestResult = (item) => {
            const seq = Number(item.seq);
            const key = profileId + ':' + seq;
            if (resultCache.has(key)) {
                return;
            }
            resultCache.set(key, { loading: true });
            const url = (config.resultBaseUrl || '') + encodeURIComponent(profileId) + '/' + seq + '/';
            fetch(url, {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json' },
            })
                .then(async (response) => {
                    let data = null;
                    try { data = await response.json(); } catch (error) {}
                    if (!response.ok) {
                        throw new Error(data && data.error ? String(data.error) : 'Query preview failed with HTTP ' + response.status);
                    }
                    return data;
                })
                .then((result) => { resultCache.set(key, { result }); })
                .catch((error) => { resultCache.set(key, { error: String(error && error.message ? error.message : error) }); })
                .finally(() => {
                    if (state.open && state.section === 'queries' && state.currentId === profileId
                        && Number(state.querySeq) === seq && state.queryTab === 'result') {
                        renderDetail();
                    }
                });
        };

        const renderDetail = () => {
            const item = visible.find((candidate) => Number(candidate.seq) === Number(state.querySeq));
            if (!item) {
                detailEl.innerHTML = '<div class="mmdb-empty">Select a query to inspect its details.</div>';
                return;
            }
            const seq = Number(item.seq);
            const type = queryType(item.sql || '');
            const group = groupByShape.get(item.sql_shape);
            const explainReason = explainDisabledReason(item, type);
            const tabs = '<div class="mmdb-detail-tabs" role="tablist" aria-label="Query views">'
                + '<button type="button" role="tab" aria-selected="' + (state.queryTab === 'overview' ? 'true' : 'false')
                + '" class="mmdb-qtab' + (state.queryTab === 'overview' ? ' active' : '')
                + '" data-qtab="overview">Overview</button>'
                + '<button type="button" role="tab" aria-selected="' + (state.queryTab === 'explain' ? 'true' : 'false')
                + '" class="mmdb-qtab' + (state.queryTab === 'explain' ? ' active' : '')
                + '" data-qtab="explain"' + (explainReason ? ' disabled title="' + esc(explainReason) + '"' : '')
                + '>Explain</button>'
                + '<button type="button" role="tab" aria-selected="' + (state.queryTab === 'result' ? 'true' : 'false')
                + '" class="mmdb-qtab' + (state.queryTab === 'result' ? ' active' : '')
                + '" data-qtab="result"' + (explainReason ? ' disabled title="' + esc(explainReason) + '"' : '')
                + '>Result</button>'
                + '</div>';
            let body = '';
            const key = profileId + ':' + seq;
            if (state.queryTab === 'explain') {
                if (explainReason) {
                    body = '<div class="mmdb-empty">' + esc(explainReason) + '</div>';
                } else {
                    const cached = explainCache.get(key);
                    if (!cached) {
                        requestExplain(item);
                        body = '<div class="mmdb-empty">Running EXPLAIN on the read connection...</div>';
                    } else if (cached.loading) {
                        body = '<div class="mmdb-empty">Running EXPLAIN on the read connection...</div>';
                    } else if (cached.error) {
                        body = '<div class="mmdb-alert">' + esc(cached.error) + '</div>'
                            + '<div class="mmdb-detail-actions"><button type="button" class="mmdb-link-btn" data-explain-retry="1">Retry EXPLAIN</button></div>';
                    } else {
                        body = renderExplainPlan(cached.result);
                    }
                }
            } else if (state.queryTab === 'result') {
                if (explainReason) {
                    body = '<div class="mmdb-empty">' + esc(explainReason) + '</div>';
                } else {
                    const cached = resultCache.get(key);
                    if (!cached) {
                        requestResult(item);
                        body = '<div class="mmdb-empty">Running SELECT preview on the read connection...</div>';
                    } else if (cached.loading) {
                        body = '<div class="mmdb-empty">Running SELECT preview on the read connection...</div>';
                    } else if (cached.error) {
                        body = '<div class="mmdb-alert">' + esc(cached.error) + '</div>'
                            + '<div class="mmdb-detail-actions"><button type="button" class="mmdb-link-btn" data-result-retry="1">Retry SELECT</button></div>';
                    } else {
                        body = renderQueryResult(cached.result);
                    }
                }
            } else {
                body = renderQueryOverview(item, profile, type, group);
            }
            detailEl.innerHTML = '<div class="mmdb-detail-head"><div class="mmdb-detail-title"><h2>Query #' + esc(seq)
                + '</h2><p>' + esc(type === 'other' ? 'SQL' : type.toUpperCase()) + ' / ' + esc(item.driver || '')
                + ' / ' + esc(fmtMs(item.duration_ms)) + ' ms</p></div>' + tabs
                + '</div><div class="mmdb-detail-body">' + body + '</div>';
        };

        listEl.addEventListener('click', (event) => {
            const row = event.target.closest('[data-q-seq]');
            if (!row) {
                return;
            }
            state.querySeq = Number(row.getAttribute('data-q-seq'));
            state.queryTab = 'overview';
            drawList();
        });
        detailEl.addEventListener('click', (event) => {
            const tab = event.target.closest('[data-qtab]');
            if (tab && !tab.disabled) {
                const requestedTab = tab.getAttribute('data-qtab');
                state.queryTab = ['explain', 'result'].includes(requestedTab) ? requestedTab : 'overview';
                renderDetail();
                return;
            }
            const retry = event.target.closest('[data-explain-retry]');
            if (retry) {
                const item = visible.find((candidate) => Number(candidate.seq) === Number(state.querySeq));
                if (item) {
                    explainCache.delete(profileId + ':' + Number(item.seq));
                    renderDetail();
                }
                return;
            }
            const resultRetry = event.target.closest('[data-result-retry]');
            if (resultRetry) {
                const item = visible.find((candidate) => Number(candidate.seq) === Number(state.querySeq));
                if (item) {
                    resultCache.delete(profileId + ':' + Number(item.seq));
                    renderDetail();
                }
            }
        });
        detailEl.addEventListener('change', (event) => {
            const select = event.target.closest('[data-role="q-run-select"]');
            if (!select) {
                return;
            }
            state.querySeq = Number(select.value);
            state.queryTab = 'overview';
            drawList();
        });
        searchEl.addEventListener('input', drawList);
        filterEl.addEventListener('change', drawList);
        sortEl.addEventListener('change', drawList);
        bindCoreSwitch(content, drawList);
        drawList();
    }

    function queryRow(item, repeated, selected, threshold) {
        const type = queryType(item.sql || '');
        const label = type === 'other' ? 'SQL' : type.toUpperCase();
        const slow = Number(item.duration_ms || 0) >= threshold;
        const first = Array.isArray(item.callsite) && item.callsite[0] ? item.callsite[0] : null;
        const source = first ? String(first.file || '') + ':' + String(first.line || 0) : '';
        const snippet = truncate(String(item.sql || '').replace(/\s+/g, ' ').trim(), 220);
        return '<button type="button" class="mmdb-query-row' + (selected ? ' selected' : '') + (repeated ? ' repeated' : '')
            + (slow ? ' slow' : '') + '" data-q-seq="' + esc(item.seq ?? '') + '" title="' + esc(item.sql || '') + '">'
            + '<span class="mmdb-query-type' + (type === 'read' ? ' read' : (type === 'write' ? ' write' : '')) + '">' + esc(label) + '</span>'
            + '<span class="mmdb-query-row-main"><span class="mmdb-query-snippet">' + esc(snippet) + '</span>'
            + '<span class="mmdb-query-sub">' + esc(item.driver || '') + (source ? ' / ' + esc(source) : '')
            + (item.error ? ' / error' : '') + '</span></span>'
            + '<span class="mmdb-query-time">' + esc(fmtMs(item.duration_ms)) + ' ms</span>'
            + '</button>';
    }

    function renderQueryOverview(item, profile, type, group) {
        const queries = profile.queries || {};
        const totalDuration = Number(queries.total_duration_ms || 0);
        const share = totalDuration > 0 ? (Number(item.duration_ms || 0) / totalDuration) * 100 : 0;
        let html = '';
        if (group && Number(group.count || 0) > 1) {
            const runs = (Array.isArray(queries.items) ? queries.items : [])
                .filter((candidate) => candidate.sql_shape === item.sql_shape)
                .sort((a, b) => Number(a.seq || 0) - Number(b.seq || 0));
            const average = Number(group.total_duration_ms || 0) / Math.max(1, Number(group.count || 0));
            const distinctValues = Number(group.distinct_values ?? group.distinct_bindings ?? 0);
            html += '<div class="mmdb-repeat-box">'
                + '<div class="mmdb-item-head">' + badge('Repeated query pattern', 'warn')
                + badge(String(group.count) + ' runs')
                + badge(String(distinctValues) + ' distinct value' + (distinctValues === 1 ? '' : 's'))
                + badge('avg ' + fmtMs(average) + ' ms')
                + badge('total ' + fmtMs(Number(group.total_duration_ms || 0)) + ' ms')
                + (group.n_plus_one_candidate ? badge('N+1 candidate', 'error') : '') + '</div>'
                + '<div class="mmdb-callsite">The same normalized SQL shape ran ' + esc(group.count) + ' times'
                + (distinctValues > 1
                    ? ' with ' + esc(distinctValues) + ' different value sets'
                    : ' with identical values')
                + '. Confirm whether the work belongs in a loop or can be collapsed.</div>'
                + '<label>Repeated run<select data-role="q-run-select">'
                + runs.map((run) => '<option value="' + esc(run.seq) + '"'
                    + (Number(run.seq) === Number(item.seq) ? ' selected' : '') + '>#' + esc(run.seq)
                    + ' - ' + esc(fmtMs(run.duration_ms)) + ' ms</option>').join('')
                + '</select></label>'
                + '</div>';
        }
        html += '<h3>Full query</h3>' + sqlBox(item.sql || '', 'SQL');
        html += '<div class="mmdb-cards">'
            + card('Duration', fmtMs(item.duration_ms) + ' ms')
            + card('Query share', share.toFixed(1) + '%', 'of SQL time')
            + card('Type', type === 'other' ? 'SQL' : type.toUpperCase())
            + card('Connection', item.driver || 'default')
            + (item.row_count !== null && item.row_count !== undefined ? card('Rows', String(item.row_count)) : '')
            + '</div>';
        if (item.error) {
            html += '<h3>Error</h3>' + codeBox(item.error, 'Error');
        }
        html += '<h3>Bindings (' + (Array.isArray(item.bindings) ? item.bindings.length : 0) + ')</h3>'
            + codeBox(prettyJson(item.bindings || []), 'Bindings');
        const frames = Array.isArray(item.callsite) ? item.callsite : [];
        html += '<h3>Source</h3>';
        if (frames.length === 0) {
            html += '<div class="mmdb-empty">No application call site captured.</div>';
        } else {
            html += '<div class="mmdb-callsite" style="margin-bottom:6px">' + esc(callsite(frames)) + '</div>'
                + '<details open><summary>Application stack (' + frames.length + ' frames)</summary>'
                + codeBox(frames.map((frame) => String(frame.file || '') + ':' + String(frame.line || 0)
                    + '  ' + String(frame.function || '')).join('\n'), 'Application stack')
                + '</details>';
        }
        return html;
    }

    function queryType(sql) {
        const cleaned = String(sql || '').replace(/^(?:\s|--[^\n]*\n|\/\*[\s\S]*?\*\/)*/, '');
        const match = /^([A-Za-z]+)/.exec(cleaned);
        const keyword = match ? match[1].toUpperCase() : '';
        if (['SELECT', 'WITH', 'SHOW', 'EXPLAIN', 'PRAGMA', 'DESCRIBE', 'DESC'].includes(keyword)) {
            return 'read';
        }
        if (['INSERT', 'UPDATE', 'DELETE', 'REPLACE', 'ALTER', 'DROP', 'CREATE', 'TRUNCATE'].includes(keyword)) {
            return 'write';
        }
        return 'other';
    }

    function explainDisabledReason(item, type) {
        if (type !== 'read') {
            return 'EXPLAIN is available only for single read-only SELECT or WITH queries.';
        }
        const sql = String(item.sql || '');
        if (sql.includes('...[truncated]') || sql.includes('[binary:')) {
            return 'The retained SQL is incomplete and cannot be explained.';
        }
        if (hasIncompleteExplainValue(item.bindings)) {
            return 'The retained bindings are truncated; EXPLAIN requires complete bindings.';
        }
        return '';
    }

    function hasIncompleteExplainValue(value, depth) {
        const level = depth || 0;
        if (level > 8) {
            return true;
        }
        if (Array.isArray(value)) {
            if (Object.prototype.hasOwnProperty.call(value, '__omitted__')) {
                return true;
            }
            return value.some((entry) => hasIncompleteExplainValue(entry, level + 1));
        }
        if (value && typeof value === 'object') {
            if (Object.prototype.hasOwnProperty.call(value, '__omitted__')) {
                return true;
            }
            return Object.values(value).some((entry) => hasIncompleteExplainValue(entry, level + 1));
        }
        if (typeof value === 'string') {
            return ['...[truncated]', '[binary:'].some((marker) => value.includes(marker));
        }
        return false;
    }

    function renderExplainPlan(result) {
        const rows = Array.isArray(result.rows) ? result.rows : [];
        const columns = Array.isArray(result.columns) && result.columns.length
            ? result.columns
            : (rows[0] && typeof rows[0] === 'object' && !Array.isArray(rows[0]) ? Object.keys(rows[0]) : []);
        let html = '<div class="mmdb-item-head">'
            + badge(result.driver || 'database', 'accent')
            + badge(fmtMs(result.duration_ms) + ' ms')
            + badge(String(result.total_rows ?? rows.length) + ' plan rows')
            + '</div>'
            + '<div class="mmdb-explain-note">' + esc(result.note || '') + '</div>';
        if (rows.length === 0) {
            html += '<div class="mmdb-empty">No plan rows returned.</div>';
        } else if (columns.length > 0 && rows.every((row) => row && typeof row === 'object' && !Array.isArray(row))) {
            html += '<div class="mmdb-explain-plan mmdb-result-scroll"><table class="mmdb-table mmdb-result-table"><thead><tr>'
                + columns.map((column) => '<th>' + esc(column) + '</th>').join('')
                + '</tr></thead><tbody>'
                + rows.map((row) => '<tr>' + columns.map((column) => '<td>'
                    + esc(formatPlanCell(row[column])) + '</td>').join('') + '</tr>').join('')
                + '</tbody></table></div>';
        } else {
            html += codeBox(prettyJson(rows), 'EXPLAIN plan');
        }
        if (Number(result.omitted || 0) > 0) {
            html += noteBox(String(result.omitted) + ' plan rows omitted.');
        }
        html += '<div class="mmdb-detail-actions"><button type="button" class="mmdb-link-btn" data-explain-retry="1">'
            + 'Run EXPLAIN again</button></div>';
        return html;
    }

    function renderQueryResult(result) {
        const rows = Array.isArray(result.rows) ? result.rows : [];
        const columns = Array.isArray(result.columns) && result.columns.length
            ? result.columns
            : (rows[0] && typeof rows[0] === 'object' ? Object.keys(rows[0]) : []);
        let html = '<div class="mmdb-item-head">' + badge(result.driver || 'database', 'accent')
            + badge(String(rows.length) + ' rows shown')
            + (result.truncated ? badge('more rows available', 'warn') : badge('complete result', 'ok'))
            + badge(fmtMs(result.duration_ms) + ' ms') + '</div>'
            + '<div class="mmdb-explain-note">' + esc(result.note || '') + '</div>';
        if (rows.length === 0) {
            html += '<div class="mmdb-empty">Query returned no rows.</div>';
        } else {
            html += '<div class="mmdb-explain-plan mmdb-result-scroll"><table class="mmdb-table mmdb-result-table"><thead><tr>'
                + columns.map((column) => '<th>' + esc(column) + '</th>').join('')
                + '</tr></thead><tbody>'
                + rows.map((row) => '<tr>' + columns.map((column) => '<td>' + esc(formatPlanCell(row[column])) + '</td>').join('') + '</tr>').join('')
                + '</tbody></table></div>';
        }
        html += '<div class="mmdb-detail-actions"><button type="button" class="mmdb-link-btn" data-result-retry="1">Run SELECT again</button></div>';
        return html;
    }

    function renderEvents(profile) {
        const data = profile.events || {};
        const observers = Array.isArray(data.observers) ? data.observers : [];
        if (observers.length === 0) {
            return '<div class="mmdb-empty">No observer timings were captured for this request. Profiler timers are required.</div>';
        }
        const areaCounts = {};
        observers.forEach((observer) => {
            (Array.isArray(observer.areas) ? observer.areas : []).forEach((area) => {
                if (area) areaCounts[area] = (areaCounts[area] || 0) + 1;
            });
        });
        const areas = Object.keys(areaCounts).sort();
        if (!['all', ...areas].includes(state.eventsAreaFilter)) state.eventsAreaFilter = 'all';
        let html = '<h3>Summary</h3><div class="mmdb-cards">'
            + card('Observer timers', String(data.count ?? observers.length))
            + card('Configured events', String(data.configured_events ?? 0))
            + card('Configured observers', String(data.configured_observers ?? 0))
            + card('Matched observers', String(data.matched_observers ?? 0))
            + '</div>'
            + noteBox('Runtime observer executions come from Profiler OBSERVER timers. Event names and areas come from the configured event registry; the dispatch sequence itself needs a core hook.');
        html += '<h3>Observers run (' + observers.length + ')</h3>'
            + '<div class="mmdb-toolbar-inline"><select class="mmdb-input" data-role="events-area-filter" aria-label="Filter observers by area" style="flex:0 1 190px">'
            + ['all', ...areas].map((area) => '<option value="' + esc(area) + '"' + (area === state.eventsAreaFilter ? ' selected' : '') + '>'
                + (area === 'all' ? 'All areas' : esc(area)) + (area === 'all' ? ' (' + observers.length + ')' : ' (' + esc(areaCounts[area]) + ')') + '</option>').join('')
            + '</select>'
            + '<label class="mmdb-callsite" style="display:inline-flex;align-items:center;gap:4px">min ms <input class="mmdb-input" type="number" min="0" step="0.5" value="' + esc(state.eventsMinMs || 0) + '" data-role="events-min-ms" style="flex:0 1 80px;width:80px"></label>'
            + coreSwitch()
            + '<span class="mmdb-toolbar-meta" data-role="events-filter-count"></span></div>'
            + '<table class="mmdb-table"><thead><tr><th>Observer</th><th>Area</th><th>Events</th><th class="num">Count</th><th class="num">Total ms</th></tr></thead><tbody>'
            + observers.map((observer) => {
                const links = Array.isArray(observer.events) ? observer.events : [];
                const rowAreas = Array.isArray(observer.areas) && observer.areas.length
                    ? observer.areas
                    : links.map((link) => link.area).filter((area) => area);
                const uniqueAreas = Array.from(new Set(rowAreas));
                const eventNames = Array.from(new Set(links.map((link) => link.event).filter((event) => event)));
                const eventsText = eventNames.length ? eventNames.join(', ') : 'not mapped';
                const classText = links.length && links[0].class ? links[0].class + '::' + (links[0].method || '') : '';
                return '<tr data-event-areas="' + esc(JSON.stringify(uniqueAreas)) + '" data-event-ms="' + esc(Number(observer.sum_ms || 0)) + '" data-event-core="' + (observer.core ? '1' : '0') + '"><td><strong>' + esc(observer.observer || '') + '</strong>'
                    + (classText ? '<div class="mmdb-callsite">' + esc(classText) + '</div>' : '')
                    + '</td><td>' + (uniqueAreas.length ? uniqueAreas.map((area) => badge(area, 'accent')).join(' ') : '<span class="mmdb-muted">n/a</span>')
                    + '</td><td class="mmdb-callsite">' + esc(eventsText) + '</td><td class="num">' + esc(observer.count ?? 0)
                    + '</td><td class="num">' + esc(fmtMs(observer.sum_ms)) + '</td></tr>';
            }).join('')
            + '</tbody></table>'
            + (Number(data.omitted || 0) > 0 ? noteBox(String(data.omitted) + ' observers omitted.') : '');
        return html;
    }

    function initEvents(content) {
        const select = content.querySelector('[data-role="events-area-filter"]');
        const minInput = content.querySelector('[data-role="events-min-ms"]');
        if (!select) return;
        const rows = Array.from(content.querySelectorAll('[data-event-areas]'));
        const countEl = content.querySelector('[data-role="events-filter-count"]');
        const apply = () => {
            const area = select.value || 'all';
            const minMs = minInput ? Math.max(0, Number(minInput.value) || 0) : 0;
            state.eventsAreaFilter = area;
            state.eventsMinMs = minMs;
            let shown = 0;
            rows.forEach((row) => {
                let rowAreas = [];
                try { rowAreas = JSON.parse(row.getAttribute('data-event-areas') || '[]'); } catch (error) {}
                const areaMatch = area === 'all' || (Array.isArray(rowAreas) && rowAreas.includes(area));
                const msMatch = Number(row.getAttribute('data-event-ms') || 0) >= minMs;
                const coreMatch = !(state.hideCore && row.getAttribute('data-event-core') === '1');
                row.hidden = !(areaMatch && msMatch && coreMatch);
                if (!row.hidden) shown++;
            });
            if (countEl) countEl.textContent = shown + ' / ' + rows.length + ' observers shown';
        };
        select.addEventListener('change', apply);
        if (minInput) { minInput.addEventListener('input', apply); minInput.addEventListener('change', apply); }
        bindCoreSwitch(content, apply);
        apply();
    }

    function renderTimeline(profile) {
        const timeline = profile.timeline || {};
        const blocks = Array.isArray(timeline.blocks) ? timeline.blocks : [];
        const timers = Array.isArray(timeline.timers) ? timeline.timers : [];
        const meta = profile.meta || {};
        const blocksTotal = Number(timeline.blocks_total ?? blocks.length);
        const timersTotal = Number(timeline.timers_total ?? timers.length);
        const maxEnd = blocks.reduce((max, block) => Math.max(max, Number(block.start_ms || 0) + Number(block.duration_ms || 0)), 1);
        let omitted = '';
        if (Number(timeline.blocks_omitted || 0) > 0 || Number(timeline.timers_omitted || 0) > 0) {
            omitted = '<div class="mmdb-item soft"><div class="mmdb-item-head">' + badge('capture truncated', 'warn') + '</div><div class="mmdb-callsite">'
                + (Number(timeline.blocks_omitted || 0) > 0 ? String(timeline.blocks_omitted) + ' block occurrences omitted. ' : '')
                + (Number(timeline.timers_omitted || 0) > 0 ? String(timeline.timers_omitted) + ' timers omitted.' : '') + '</div></div>';
        }
        const execution = '<h3>Execution timeline</h3>'
            + '<div class="mmdb-timeline-controls"><label>Threshold <input type="number" min="0" step="1" value="3" data-role="tl-threshold"> ms</label>'
            + '<span class="mmdb-muted">Only timers with a duration at or above the threshold are shown.</span></div>'
            + '<div class="mmdb-timeline-legend">' + ['layout', 'events', 'database', 'cache', 'config', 'eav', 'core']
                .map((cat) => '<span class="mmdb-tl-legend"><i class="cat-' + cat + '"></i>' + cat + '</span>').join('') + '</div>'
            + '<div class="mmdb-tl-summary mmdb-toolbar-meta" data-role="tl-summary"></div>'
            + '<div data-role="tl-events"></div>'
            + '<div class="mmdb-muted" style="margin-top:8px;font-size:10px">Profiler timers: ' + timers.length + ' captured / ' + timersTotal + ' total.</div>';
        const blocksPanel = blocks.length === 0
            ? '<div class="mmdb-empty">No block render occurrences captured.</div>'
            : '<div class="mmdb-threshold-controls"><label>Threshold <input type="number" min="0" step="0.5" value="0" data-role="blocks-threshold"> ms</label>'
                + '<span class="mmdb-muted">Show blocks with duration at or above the threshold.</span>'
                + '<span class="mmdb-toolbar-meta" data-role="blocks-count"></span></div><div data-role="blocks-list"></div>';
        return '<div class="mmdb-cards">'
            + card('Duration', fmtMs(meta.duration_ms) + ' ms')
            + card('Timers', String(timersTotal), timers.length + ' captured')
            + card('Blocks', String(blocksTotal), blocks.length + ' captured')
            + '</div>' + omitted
            + subtabs('timeline', [
                { id: 'execution', label: 'Execution timeline', badge: timersTotal, content: execution },
                { id: 'blocks', label: 'Rendered blocks', badge: blocksTotal, content: blocksPanel },
            ]);
    }

    function timerCategory(name) {
        const timer = String(name || '');
        const lower = timer.toLowerCase();
        if (lower.startsWith('observer:') || lower.startsWith('event:') || lower.includes('dispatch event')) return 'events';
        if (lower.startsWith('block') || lower.includes('.phtml') || lower.includes('layout')) return 'layout';
        if (lower.startsWith('cache')) return 'cache';
        if (lower.includes('model_resource') || lower.includes('query') || lower.includes(' sql') || lower.startsWith('sql')) return 'database';
        if (lower.startsWith('config') || lower.includes('init_config')) return 'config';
        if (lower.startsWith('eav') || lower.includes('eav')) return 'eav';
        return 'core';
    }

    function initTimeline(content, profile) {
        const input = content.querySelector('[data-role="tl-threshold"]');
        const listEl = content.querySelector('[data-role="tl-events"]');
        const summaryEl = content.querySelector('[data-role="tl-summary"]');
        if (!input || !listEl || !summaryEl) return;
        const timers = Array.isArray(profile.timeline?.timers) ? profile.timeline.timers : [];
        const blocks = Array.isArray(profile.timeline?.blocks) ? profile.timeline.blocks : [];
        const blocksInput = content.querySelector('[data-role="blocks-threshold"]');
        const blocksList = content.querySelector('[data-role="blocks-list"]');
        const blocksCount = content.querySelector('[data-role="blocks-count"]');
        const maxEnd = blocks.reduce((max, block) => Math.max(max, Number(block.start_ms || 0) + Number(block.duration_ms || 0)), 1);
        const drawBlocks = () => {
            if (!blocksInput || !blocksList) return;
            const threshold = Math.max(0, Number(blocksInput.value) || 0);
            const visible = blocks.filter((block) => Number(block.duration_ms || 0) >= threshold);
            if (blocksCount) blocksCount.textContent = visible.length + ' / ' + blocks.length + ' blocks >= ' + threshold + ' ms';
            blocksList.innerHTML = visible.length === 0 ? '<div class="mmdb-empty">No rendered blocks above the current threshold.</div>'
                : visible.slice(0, 300).map((block) => {
                    const left = Math.max(0, (Number(block.start_ms || 0) / maxEnd) * 100);
                    const width = Math.max(0.4, (Number(block.duration_ms || 0) / maxEnd) * 100);
                    const style = 'left:' + left.toFixed(2) + '%;width:' + Math.min(100 - left, width).toFixed(2) + '%';
                    const depth = Math.min(8, Number(block.depth || 0));
                    return '<div class="mmdb-timeline-row">'
                        + '<span class="mmdb-timeline-time">' + esc(fmtMs(block.duration_ms)) + ' ms</span>'
                        + '<div class="mmdb-timeline-bar-wrap" title="' + esc((block.name || '') + ' ' + fmtMs(block.duration_ms) + ' ms') + '">'
                        + '<div class="mmdb-timeline-bar" style="' + style + '"></div></div>'
                        + '<div class="mmdb-callsite" style="padding-left:' + (9 + depth * 11) + 'px">' + esc(block.name || '')
                        + ' <span class="mmdb-muted">' + esc(block.class || '') + (block.template ? ' / ' + esc(block.template) : '') + '</span></div></div>';
                }).join('') + (visible.length > 300 ? noteBox((visible.length - 300) + ' more blocks not shown. Raise the threshold or narrow the view.') : '');
        };
        const draw = () => {
            const threshold = Math.max(0, Number(input.value) || 0);
            const visible = timers.filter((timer) => Number(timer.sum_ms || 0) >= threshold)
                .sort((a, b) => Number(b.sum_ms || 0) - Number(a.sum_ms || 0));
            const max = Math.max(1, ...visible.map((timer) => Number(timer.sum_ms || 0)));
            summaryEl.textContent = visible.length + ' / ' + timers.length + ' timers >= ' + threshold + ' ms';
            if (visible.length === 0) {
                listEl.innerHTML = '<div class="mmdb-empty">No timers above the current threshold.</div>';
                return;
            }
            listEl.innerHTML = '<div class="mmdb-item"><table class="mmdb-table"><thead><tr><th>Category</th><th>Timer</th><th class="num">Count</th><th class="num">Total ms</th><th>Share</th></tr></thead><tbody>'
                + visible.map((timer) => {
                    const category = timerCategory(timer.name);
                    const ms = Number(timer.sum_ms || 0);
                    const width = Math.max(1, Math.round((ms / max) * 100));
                    return '<tr><td>' + badge(category, 'cat-badge cat-' + category) + '</td><td>'
                        + '<span class="mmdb-tl-name">' + esc(timer.name || '') + '</span></td><td class="num">' + esc(timer.count ?? 0)
                        + '</td><td class="num">' + esc(fmtMs(ms)) + '</td><td class="mmdb-tl-bar-cell"><span class="mmdb-tl-bar cat-' + category + '" style="width:' + width + '%"></span></td></tr>';
                }).join('')
                + '</tbody></table></div>';
        };
        input.addEventListener('input', draw);
        input.addEventListener('change', draw);
        if (blocksInput) {
            blocksInput.addEventListener('input', drawBlocks);
            blocksInput.addEventListener('change', drawBlocks);
            drawBlocks();
        }
        draw();
    }

    function blockCacheInfo(block) {
        const scope = String(block && block.cache_scope || '');
        if (scope === '') {
            return { scopeLabel: 'n/a', scopeTone: '', statusLabel: '', statusTone: '', ttlText: '', title: 'Cache scope unavailable in this profile' };
        }
        if (scope === 'ancestor') {
            return { scopeLabel: 'inside cached', scopeTone: 'warn', statusLabel: '', statusTone: '', ttlText: '', title: 'Template hints color: orange. Rendered inside a cached ancestor block.' };
        }
        if (scope !== 'self') {
            return { scopeLabel: 'not cached', scopeTone: 'error', statusLabel: '', statusTone: '', ttlText: '', title: 'Template hints color: red. Block and its ancestors have no cache_lifetime.' };
        }
        const lifetime = block.cache_lifetime;
        const lifetimeText = lifetime === false
            ? 'default lifetime'
            : (lifetime === null || lifetime === undefined ? 'not cacheable' : String(lifetime) + 's');
        const status = String(block.cache_status || 'unknown');
        const statusMap = {
            hit: ['hit', 'ok'],
            miss: ['miss', 'warn'],
            saved: ['saved', 'ok'],
            unknown: ['', ''],
        };
        const entry = statusMap[status] || statusMap.unknown;
        const ttl = Number(block.cache_ttl);
        const hasTtl = block.cache_ttl !== null && block.cache_ttl !== undefined && Number.isFinite(ttl);
        let ttlText = '';
        if (hasTtl) {
            ttlText = 'TTL ' + fmtSeconds(ttl) + (block.cache_ttl_default ? ' default' : '');
            const remaining = Number(block.cache_ttl_remaining);
            if (block.cache_ttl_remaining !== null && block.cache_ttl_remaining !== undefined && Number.isFinite(remaining) && remaining !== ttl) {
                ttlText += ' / ' + remaining + 's left';
            }
        }
        return {
            scopeLabel: 'cacheable',
            scopeTone: 'ok',
            statusLabel: entry[0],
            statusTone: entry[1],
            ttlText,
            title: 'Template hints color: green. cache_lifetime: ' + lifetimeText
                + (hasTtl ? ' / effective ' + ttl + 's' + (block.cache_ttl_default ? ' (default global/cache/lifetime)' : '') : '')
                + (block.cache_ttl_remaining !== null && block.cache_ttl_remaining !== undefined ? ' / remaining ' + block.cache_ttl_remaining + 's' : '')
                + (block.cache_key ? ' / key ' + block.cache_key : ''),
        };
    }

    function layoutThemeFromPath(path) {
        const match = String(path || '').match(/app\/design\/frontend\/([^/]+\/[^/]+)\/layout\//);
        return match ? match[1] : '';
    }

    function cacheFilterOptions(selected) {
        return [['all', 'All cache states'], ['none', 'Not cached'], ['ancestor', 'Inside cached ancestor'], ['self', 'Cacheable'], ['hit', 'Cached hit'], ['miss', 'Cache miss']]
            .map(([value, label]) => '<option value="' + value + '"' + (value === (selected || 'all') ? ' selected' : '') + '>' + label + '</option>').join('');
    }

    function renderLayout(profile) {
        const layout = profile.layout || {};
        const request = profile.request || {};
        const handles = Array.isArray(layout.handles) ? layout.handles : [];
        const files = Array.isArray(layout.xml_files) ? layout.xml_files : [];
        const blocks = Array.isArray(layout.blocks) ? layout.blocks : [];
        const warnings = Array.isArray(layout.warnings) ? layout.warnings : [];
        const removedBlocks = Array.isArray(layout.removed_blocks) ? layout.removed_blocks : [];
        const designChain = Array.isArray(layout.design_chain) && layout.design_chain.length
            ? layout.design_chain.join(' -> ')
            : [layout.package, layout.theme].filter(Boolean).join(' -> ');
        const templateCount = Number(layout.template_count ?? blocks.filter((block) => block.template).length);
        const orphanCount = layout.block_count !== undefined && blocks.length >= Number(layout.block_count)
            ? blocks.filter((block) => !block.parent && block.name !== 'root').length
            : null;
        let totalMs = blocks.reduce((sum, block) => sum + (Number(block.render_ms) || 0), 0);
        const notCachedCount = blocks.filter((block) => String(block.cache_scope || '') === 'none').length;
        const summary = '<div class="mmdb-cards">'
            + card('Render time', fmtMs(totalMs) + ' ms')
            + card('Blocks', String(layout.block_count ?? blocks.length), layout.blocks_omitted ? String(layout.blocks_omitted) + ' omitted' : '')
            + card('Templates', String(templateCount))
            + card('Not cached', String(notCachedCount), 'blocks with cache off')
            + card('Handles', String(handles.length))
            + card('Update files', String(files.length), String(layout.update_chunks || 0) + ' update chunks')
            + card('Warnings', String(warnings.length), warnings.length ? 'review needed' : '')
            + '</div>';
        const treePanel = (warnings.length > 0
            ? '<h3>Warnings (' + warnings.length + ')</h3>' + warnings.map((warning) => '<article class="mmdb-item repeated"><div class="mmdb-item-head">'
                + badge(warning.block || 'block', 'warn') + '</div><div class="mmdb-callsite">' + esc(warning.message || '') + '</div></article>').join('')
            : '')
            + '<h3>Rendering tree</h3>'
            + '<div class="mmdb-tree-legend" aria-label="Rendering tree color legend">'
                + '<span><i class="mmdb-tree-dot name"></i>block name</span>'
                + '<span><i class="mmdb-tree-dot type"></i>type</span>'
                + '<span><i class="mmdb-tree-dot template"></i>template</span>'
                + '<span><i class="mmdb-tree-dot theme"></i>theme</span>'
                + '</div>'
            + (blocks.length > 0 ? '<div class="mmdb-threshold-controls"><label>Threshold <input type="number" min="0" step="0.5" value="' + esc(state.layoutThreshold) + '" data-role="layout-threshold"> ms</label>'
                + '<label>Cache <select class="mmdb-input" data-role="tree-cache-filter" aria-label="Filter tree by cache status" style="flex:0 1 200px">'
                + cacheFilterOptions(state.blocksCacheFilter) + '</select></label>'
                + '<span class="mmdb-muted">Show blocks with render time at or above the threshold; ancestors stay visible and children of matching branches can be expanded.</span>'
                + '<span class="mmdb-toolbar-meta" data-role="layout-count"></span></div><div data-role="layout-tree"></div>' : renderBlockTree(blocks).html)
            + (Number(layout.blocks_omitted || 0) > 0 ? noteBox(String(layout.blocks_omitted) + ' blocks omitted at capture time.') : '');
        const blocksPanel = blocks.length === 0 ? '<div class="mmdb-empty">No blocks recorded.</div>'
            : '<div class="mmdb-toolbar-inline"><select class="mmdb-input" data-role="blocks-cache-filter" aria-label="Filter blocks by cache status" style="flex:0 1 210px">'
                + cacheFilterOptions(state.blocksCacheFilter)
                + '</select><span class="mmdb-toolbar-meta" data-role="blocks-filter-count"></span></div>'
                + '<div class="mmdb-muted" style="margin:4px 0 6px;font-size:10px">Badge colors match template hints: red not cached, orange inside cached ancestor, green cacheable. Template hints wrap only rendered template files and can repeat; this table lists every layout block, including containers and cached children that render no template.</div>'
                + '<table class="mmdb-table"><thead><tr><th>Block</th><th>Class</th><th>Template</th><th>Cache</th><th class="num">Render ms</th></tr></thead><tbody>'
                + blocks.map((block) => {
                    const cacheInfo = blockCacheInfo(block);
                    const cacheBadges = badge(cacheInfo.scopeLabel, cacheInfo.scopeTone)
                        + (cacheInfo.statusLabel ? ' ' + badge(cacheInfo.statusLabel, cacheInfo.statusTone) : '');
                    return '<tr data-block-core="' + (block.core ? '1' : '0')
                        + '" data-block-cache-scope="' + esc(block.cache_scope || '') + '" data-block-cache-status="' + esc(block.cache_status || '') + '">'
                        + '<td><strong>' + esc(block.name || '') + '</strong>'
                        + (block.parent ? '<div class="mmdb-callsite">parent: ' + esc(block.parent) + '</div>' : '')
                        + (block.alias && block.alias !== block.name ? '<div class="mmdb-callsite">alias: ' + esc(block.alias) + '</div>' : '')
                        + '</td><td class="mmdb-callsite">' + esc(block.class || '')
                        + (block.type && block.type !== block.class ? '<div class="mmdb-muted">type: ' + esc(block.type) + '</div>' : '')
                        + '</td><td class="mmdb-callsite">'
                        + esc(block.template || '') + (block.template_file ? '<div class="mmdb-muted">' + esc(block.template_file) + '</div>' : '')
                        + '</td><td title="' + esc(cacheInfo.title) + '">' + cacheBadges
                        + (cacheInfo.ttlText ? '<div class="mmdb-muted">' + esc(cacheInfo.ttlText) + '</div>' : '') + '</td>'
                        + '<td class="num">' + (block.render_ms === null || block.render_ms === undefined ? '' : esc(fmtMs(block.render_ms))) + '</td></tr>';
                }).join('')
                + '</tbody></table>';
        const activeFiles = files.filter((file) => Array.isArray(file.active_handles) && file.active_handles.length > 0).length;
        const updatesPanel = (layout.update_chunks || layout.update_xml
            ? '<h3>Merged layout updates (' + Number(layout.update_chunks || 0) + ' chunks)</h3>'
                + '<details open><summary>Runtime layout update XML</summary>' + codeBox(String(layout.update_xml || ''), 'Layout XML') + '</details>'
            : '<div class="mmdb-empty">No layout update XML captured.</div>')
            + '<h3>Layout update files (' + activeFiles + ' active of ' + files.length + ')</h3>'
            + (files.length === 0 ? '<div class="mmdb-empty">No layout update files resolved.</div>'
                : '<table class="mmdb-table"><thead><tr><th>File</th><th>Theme</th><th>Active handles</th><th>Resolved path</th></tr></thead><tbody>'
                    + files.map((file) => {
                        const active = Array.isArray(file.active_handles) ? file.active_handles : [];
                        const theme = layoutThemeFromPath(file.path);
                        return '<tr' + (active.length === 0 ? ' class="mmdb-muted"' : '') + '><td>' + esc(file.file || '') + (file.exists ? '' : ' ' + badge('missing', 'warn'))
                            + '</td><td>' + esc(theme) + '</td><td class="mmdb-callsite">'
                            + (active.length ? active.map((handle) => badge(handle)).join(' ') : '<span class="mmdb-muted">none</span>')
                            + '</td><td class="mmdb-callsite">' + esc(file.path || '') + '</td></tr>';
                    }).join('') + '</tbody></table>')
            + (removedBlocks.length > 0
                ? '<h3>Removed blocks (' + removedBlocks.length + ')</h3><div class="mmdb-chips">' + removedBlocks.map((name) => badge(name, 'warn')).join('') + '</div>'
                : '');
        const handlesPanel = handles.length === 0 ? '<div class="mmdb-empty">No handles captured.</div>'
            : '<table class="mmdb-table"><thead><tr><th class="num">#</th><th>Handle (load order)</th></tr></thead><tbody>'
                + handles.map((handle, index) => '<tr><td class="num">' + (index + 1) + '</td><td>' + esc(handle) + '</td></tr>').join('')
                + '</tbody></table>';
        const storeLabel = String(request.store_code || '') + (request.store_name ? ' (' + String(request.store_name) + ')' : '');
        const packagePanel = '<h3>Request info</h3><dl class="mmdb-kv">'
            + kv('Route', request.full_action_name || '')
            + kv('Module', request.controller_module || request.module || '')
            + kv('Controller', request.controller_class || '')
            + kv('Action', request.controller_method || (request.action ? String(request.action) + 'Action' : ''))
            + kv('Store', storeLabel)
            + kv('Design', designChain)
            + '</dl><h3>Layout package</h3><dl class="mmdb-kv">'
            + kv('Area', layout.area || '')
            + kv('Package', layout.package || '')
            + kv('Layout theme', layout.theme || '')
            + kv('Handles', String(handles.length))
            + kv('Blocks', String(layout.block_count ?? blocks.length))
            + kv('Templates', String(templateCount))
            + (orphanCount !== null ? kv('Orphan blocks', String(orphanCount)) : '')
            + kv('Update files', String(files.length) + ' (' + activeFiles + ' active)')
            + kv('Removed blocks', String(removedBlocks.length))
            + kv('Warnings', String(warnings.length))
            + '</dl>';
        const coreOption = '<div class="mmdb-toolbar-inline">' + coreSwitch()
            + '<span class="mmdb-muted">Hide core blocks and templates</span></div>';
        return summary + coreOption + subtabs('layout', [
            { id: 'tree', label: 'Rendering tree', badge: layout.block_count ?? blocks.length, content: treePanel },
            { id: 'blocks', label: 'Blocks', badge: blocks.length, content: blocksPanel },
            { id: 'updates', label: 'Layout XML', badge: activeFiles + '/' + files.length, content: updatesPanel },
            { id: 'handles', label: 'Layout handles', badge: handles.length, content: handlesPanel },
            { id: 'package', label: 'Request & package', content: packagePanel },
        ]);
    }

    function renderBlockTree(blocks, threshold, hideCore, cacheFilter) {
        if (!Array.isArray(blocks) || blocks.length === 0) {
            return { html: '<div class="mmdb-empty">No blocks recorded.</div>', visible: 0, matched: 0, hidden_core: 0 };
        }
        const originalCount = blocks.length;
        let hiddenCore = 0;
        if (hideCore) {
            const allByName = new Map();
            blocks.forEach((block) => { if (block && block.name) allByName.set(String(block.name), block); });
            const coreNames = new Set(blocks.filter((block) => block && block.core).map((block) => String(block.name || '')));
            const resolveParent = (parent, seen) => {
                const key = String(parent || '');
                if (!key || !coreNames.has(key)) return key;
                if (seen.has(key)) return '';
                seen.add(key);
                const parentBlock = allByName.get(key);
                return resolveParent(parentBlock ? parentBlock.parent : '', seen);
            };
            const filtered = blocks.filter((block) => block && !block.core)
                .map((block) => Object.assign({}, block, { parent: resolveParent(block.parent, new Set([String(block.name || '')])) }));
            hiddenCore = originalCount - filtered.length;
            blocks = filtered;
        }
        const minMs = Math.max(0, Number(threshold) || 0);
        const byName = new Map();
        blocks.forEach((block) => { if (block && block.name) { byName.set(String(block.name), block); } });
        const children = new Map();
        const roots = [];
        blocks.forEach((block) => {
            if (!block) return;
            const parent = block.parent && byName.has(String(block.parent)) && block.parent !== block.name ? String(block.parent) : null;
            if (parent) {
                if (!children.has(parent)) children.set(parent, []);
                children.get(parent).push(block);
            } else {
                roots.push(block);
            }
        });
        const renderMsOf = (block) => block.render_ms === null || block.render_ms === undefined ? null : Number(block.render_ms) || 0;
        const totalRender = blocks.reduce((sum, block) => sum + (Number(block.render_ms) || 0), 0);
        const included = new Set();
        const active = new Map();
        const matched = new Set();
        const visited = new Set();
        const includeSubtree = (block) => {
            const name = String(block && block.name || '');
            if (!name || included.has(name)) return;
            included.add(name);
            (children.get(name) || []).forEach(includeSubtree);
        };
        const mark = (block) => {
            const name = String(block && block.name || '');
            if (!name || visited.has(name)) return false;
            visited.add(name);
            const kids = children.get(name) || [];
            let childActive = false;
            kids.forEach((kid) => { if (mark(kid)) childActive = true; });
            const ms = renderMsOf(block);
            const isMatch = minMs === 0 || (ms !== null && ms >= minMs);
            if (isMatch) {
                matched.add(name);
                included.add(name);
                kids.forEach(includeSubtree);
            } else if (childActive) {
                included.add(name);
            }
            const isActive = isMatch || childActive;
            active.set(name, isActive);
            return isActive;
        };
        roots.forEach(mark);
        blocks.forEach((block) => { if (block && !visited.has(String(block.name || ''))) mark(block); });
        const activeCacheFilter = String(cacheFilter || 'all');
        if (activeCacheFilter !== 'all') {
            const cacheMatches = (block) => {
                const scope = String(block.cache_scope || '');
                const status = String(block.cache_status || '');
                return (activeCacheFilter === 'none' && scope === 'none')
                    || (activeCacheFilter === 'ancestor' && scope === 'ancestor')
                    || (activeCacheFilter === 'self' && scope === 'self')
                    || (activeCacheFilter === 'hit' && status === 'hit')
                    || (activeCacheFilter === 'miss' && status === 'miss');
            };
            const byBlockName = new Map();
            blocks.forEach((block) => { if (block && block.name) byBlockName.set(String(block.name), block); });
            const keep = new Set();
            blocks.forEach((block) => {
                if (!cacheMatches(block)) return;
                let cursor = block;
                let guard = 0;
                while (cursor && cursor.name && !keep.has(String(cursor.name)) && guard++ < 300) {
                    keep.add(String(cursor.name));
                    cursor = cursor.parent ? byBlockName.get(String(cursor.parent)) : null;
                }
            });
            Array.from(included).forEach((name) => { if (!keep.has(name)) included.delete(name); });
        }
        const countSubtree = (block) => {
            const name = String(block && block.name || '');
            if (!name || !included.has(name)) return 0;
            return 1 + (children.get(name) || []).reduce((sum, kid) => sum + countSubtree(kid), 0);
        };
        const seen = new Set();
        const renderNode = (block, depth, expanded) => {
            const name = String(block.name || '');
            if (!included.has(name) || seen.has(name)) return '';
            seen.add(name);
            const kids = children.get(name) || [];
            const renderMs = renderMsOf(block);
            const share = renderMs !== null && totalRender > 0 ? (renderMs / totalRender) * 100 : 0;
            const timeText = renderMs === null ? '' : (fmtMs(renderMs) + ' ms' + (share > 0 ? ' / ' + share.toFixed(1) + '%' : ''));
            let childHtml = '';
            if (expanded) {
                childHtml = kids.map((kid) => renderNode(kid, depth + 1, true)).join('');
            } else {
                const activeKids = [];
                const collapsedKids = [];
                kids.forEach((kid) => {
                    const kidName = String(kid && kid.name || '');
                    if (!included.has(kidName)) return;
                    if (active.get(kidName)) activeKids.push(kid); else collapsedKids.push(kid);
                });
                childHtml = activeKids.map((kid) => renderNode(kid, depth + 1, false)).join('');
                if (collapsedKids.length > 0) {
                    const nestedCount = collapsedKids.reduce((sum, kid) => sum + countSubtree(kid), 0);
                    const indent = 9 + Math.min(8, depth + 1) * 14;
                    childHtml += '<details class="mmdb-tree-children"><summary style="padding-left:' + indent + 'px">Show '
                        + nestedCount + ' child block' + (nestedCount === 1 ? '' : 's') + ' below threshold</summary>'
                        + collapsedKids.map((kid) => renderNode(kid, depth + 1, true)).join('') + '</details>';
                }
            }
            const cacheInfo = blockCacheInfo(block);
            const templateMatch = String(block.template_file || '').match(/app\/design\/frontend\/([^/]+\/[^/]+)\/template\/(.+)$/);
            const templateText = templateMatch ? templateMatch[2] : (block.template || '');
            const themeText = templateMatch ? templateMatch[1] : '';
            return '<div class="mmdb-tree-node">'
                + '<div class="mmdb-tree-row' + (share > 1 ? ' slow' : '') + '" style="padding-left:' + (9 + Math.min(8, depth) * 14) + 'px">'
                + '<span class="mmdb-tree-name"><i class="mmdb-tree-dot name"></i>' + esc(name) + '</span>'
                + '<span class="mmdb-tree-meta"><i class="mmdb-tree-dot type"></i>' + esc(block.type || block.class || '')
                + (templateText ? ' <i class="mmdb-tree-dot template"></i>' + esc(templateText) : '')
                + (themeText ? ' <i class="mmdb-tree-dot theme"></i>' + esc(themeText) : '')
                + (cacheInfo.scopeLabel !== 'n/a'
                    ? ' <span class="mmdb-tree-cache" title="' + esc(cacheInfo.title) + '">' + badge(cacheInfo.scopeLabel, cacheInfo.scopeTone)
                        + (cacheInfo.statusLabel ? ' ' + badge(cacheInfo.statusLabel, cacheInfo.statusTone) : '')
                        + (cacheInfo.ttlText ? ' <span class="mmdb-tree-ttl">' + esc(cacheInfo.ttlText) + '</span>' : '') + '</span>'
                    : '') + '</span>'
                + '<span class="mmdb-tree-time">' + esc(timeText) + '</span>'
                + '</div>' + childHtml + '</div>';
        };
        const mainRoots = roots.filter((block) => String(block.name || '') === 'root');
        const orphanRoots = roots.filter((block) => String(block.name || '') !== 'root');
        let html = mainRoots.map((block) => renderNode(block, 0, false)).join('');
        if (orphanRoots.length > 0) {
            html += '<div class="mmdb-tree-section-label">Orphan blocks (' + orphanRoots.length + ')</div>'
                + orphanRoots.map((block) => renderNode(block, 0, false)).join('');
        }
        const remaining = blocks.filter((block) => block && block.name && !seen.has(String(block.name)));
        if (remaining.length > 0) {
            html += '<div class="mmdb-tree-section-label">Other blocks</div>' + remaining.map((block) => renderNode(block, 0, false)).join('');
        }
        if (included.size === 0) {
            return {
                html: '<div class="mmdb-empty">' + (blocks.length === 0 && hiddenCore > 0 ? 'All blocks were excluded as core.' : 'No blocks match the current tree filters.') + '</div>',
                visible: 0,
                matched: 0,
                hidden_core: hiddenCore,
            };
        }
        return { html: '<div class="mmdb-tree">' + html + '</div>', visible: included.size, matched: matched.size, hidden_core: hiddenCore };
    }

    function initLayout(content, profile) {
        const input = content.querySelector('[data-role="layout-threshold"]');
        const treeEl = content.querySelector('[data-role="layout-tree"]');
        const countEl = content.querySelector('[data-role="layout-count"]');
        if (!input || !treeEl) return;
        const blocks = Array.isArray(profile.layout?.blocks) ? profile.layout.blocks : [];
        const blockRows = Array.from(content.querySelectorAll('[data-block-core]'));
        const cacheFilter = content.querySelector('[data-role="blocks-cache-filter"]');
        const treeCacheFilter = content.querySelector('[data-role="tree-cache-filter"]');
        const blocksCountEl = content.querySelector('[data-role="blocks-filter-count"]');
        const setCacheFilter = (value) => {
            state.blocksCacheFilter = value || 'all';
            if (cacheFilter) cacheFilter.value = state.blocksCacheFilter;
            if (treeCacheFilter) treeCacheFilter.value = state.blocksCacheFilter;
        };
        setCacheFilter(state.blocksCacheFilter || 'all');
        const applyBlockRows = () => {
            const cache = state.blocksCacheFilter || 'all';
            let shown = 0;
            blockRows.forEach((row) => {
                const scope = row.getAttribute('data-block-cache-scope') || '';
                const status = row.getAttribute('data-block-cache-status') || '';
                const coreMatch = !(state.hideCore && row.getAttribute('data-block-core') === '1');
                const cacheMatch = cache === 'all'
                    || (cache === 'none' && scope === 'none')
                    || (cache === 'ancestor' && scope === 'ancestor')
                    || (cache === 'self' && scope === 'self')
                    || (cache === 'hit' && status === 'hit')
                    || (cache === 'miss' && status === 'miss');
                row.hidden = !(coreMatch && cacheMatch);
                if (!row.hidden) shown++;
            });
            if (blocksCountEl) blocksCountEl.textContent = shown + ' / ' + blockRows.length + ' blocks shown';
        };
        const draw = () => {
            const threshold = Math.max(0, Number(input.value) || 0);
            state.layoutThreshold = threshold;
            const result = renderBlockTree(blocks, threshold, state.hideCore, state.blocksCacheFilter);
            treeEl.innerHTML = result.html;
            applyBlockRows();
            if (countEl) {
                const hiddenSuffix = result.hidden_core > 0 ? ', ' + result.hidden_core + ' core hidden' : '';
                const cacheSuffix = state.blocksCacheFilter !== 'all' ? ', cache: ' + state.blocksCacheFilter : '';
                countEl.textContent = (threshold > 0
                    ? result.matched + ' matching, ' + result.visible + ' shown / ' + blocks.length + ' blocks >= ' + threshold + ' ms' + hiddenSuffix
                    : result.visible + ' / ' + blocks.length + ' blocks shown' + hiddenSuffix) + cacheSuffix;
            }
        };
        const onCacheFilterChange = (event) => {
            setCacheFilter(event.currentTarget.value);
            draw();
        };
        input.addEventListener('input', draw);
        input.addEventListener('change', draw);
        if (cacheFilter) cacheFilter.addEventListener('change', onCacheFilterChange);
        if (treeCacheFilter) treeCacheFilter.addEventListener('change', onCacheFilterChange);
        bindCoreSwitch(content, draw);
        draw();
    }

    function collectionQueryType(collection) {
        const explicit = String(collection && collection.query_type || '').trim();
        if (explicit) return explicit;
        const query = String(collection && collection.query || '');
        if (!query.trim()) return 'unknown';
        let type = 'select';
        if (/\bJOIN\b/i.test(query)) type += '+join';
        if (/\b(COUNT|SUM|AVG|MIN|MAX)\s*\(/i.test(query)) type += '+aggregate';
        if (/\bDISTINCT\b/i.test(query)) type += '+distinct';
        return type;
    }

    function renderModels(profile) {
        const data = profile.models || {};
        const models = Array.isArray(data.models) ? data.models : [];
        const collections = Array.isArray(data.collections) ? data.collections : [];
        if (models.length === 0 && collections.length === 0) {
            return '<div class="mmdb-empty">No models or collections were loaded during this request.</div>';
        }
        const summary = '<div class="mmdb-cards">'
            + card('Model events', String(data.model_events ?? 0))
            + card('Model classes', String(data.models_count ?? models.length))
            + card('Collection loads', String(data.collection_loads ?? 0))
            + card('Collection shapes', String(data.collections_count ?? collections.length))
            + '</div>' + (Number(data.omitted || 0) > 0 ? noteBox(String(data.omitted) + ' model/collection records omitted at capture time.') : '');
        const modelsPanel = models.length === 0
            ? '<div class="mmdb-empty">No model load, save or delete events captured.</div>'
            : '<table class="mmdb-table"><thead><tr><th>Model class</th><th>Resource</th><th class="num">Loads</th><th class="num">Saves</th><th class="num">Deletes</th></tr></thead><tbody>'
                + models.map((model) => '<tr data-model-core="' + (model.core ? '1' : '0') + '"><td><strong>' + esc(model.class || '') + '</strong></td><td class="mmdb-callsite">'
                    + esc(model.resource || '') + '</td><td class="num">' + esc(model.loads ?? 0) + '</td><td class="num">'
                    + esc(model.saves ?? 0) + '</td><td class="num">' + esc(model.deletes ?? 0) + '</td></tr>').join('')
                + '</tbody></table>';

        const typeCounts = {};
        const kindCounts = {};
        let incompleteTotal = 0;
        collections.forEach((collection) => {
            const type = String(collection.type || 'db');
            const kind = collectionQueryType(collection);
            typeCounts[type] = (typeCounts[type] || 0) + 1;
            kindCounts[kind] = (kindCounts[kind] || 0) + 1;
            incompleteTotal += Number(collection.incomplete || 0);
        });
        const typeOptions = ['all', ...Object.keys(typeCounts).sort()];
        const kindOptions = ['all', ...Object.keys(kindCounts).sort()];
        const collectionType = typeOptions.includes(state.collectionsTypeFilter) ? state.collectionsTypeFilter : 'all';
        const collectionKind = kindOptions.includes(state.collectionsKindFilter) ? state.collectionsKindFilter : 'all';
        const collectionSort = ['loads', 'total', 'max', 'rows', 'class'].includes(state.collectionsSort) ? state.collectionsSort : 'loads';
        let collectionsPanel = '';
        if (collections.length === 0) {
            collectionsPanel = '<div class="mmdb-empty">No collection loads captured.</div>';
        } else {
            collectionsPanel += '<div class="mmdb-toolbar-inline">'
                + '<select class="mmdb-input" data-role="collections-type-filter" aria-label="Filter collections by backend" style="flex:0 1 150px">'
                + typeOptions.map((type) => '<option value="' + esc(type) + '"' + (type === collectionType ? ' selected' : '') + '>'
                    + (type === 'all' ? 'All backends' : type.toUpperCase()) + (type !== 'all' ? ' (' + esc(typeCounts[type]) + ')' : ' (' + collections.length + ')')
                    + '</option>').join('') + '</select>'
                + '<select class="mmdb-input" data-role="collections-kind-filter" aria-label="Filter collections by query type" style="flex:0 1 200px">'
                + kindOptions.map((kind) => '<option value="' + esc(kind) + '"' + (kind === collectionKind ? ' selected' : '') + '>'
                    + (kind === 'all' ? 'All query types' : 'query: ' + esc(kind)) + (kind !== 'all' ? ' (' + esc(kindCounts[kind]) + ')' : '')
                    + '</option>').join('') + '</select>'
                + '<label class="mmdb-callsite" style="display:inline-flex;align-items:center;gap:4px">min total ms <input class="mmdb-input" type="number" min="0" step="0.1" value="' + esc(state.collectionsMinMs || 0) + '" data-role="collections-min-ms" style="flex:0 1 90px;width:90px"></label>'
                + '<select class="mmdb-input" data-role="collections-sort" aria-label="Sort collections" style="flex:0 1 150px">'
                + [['loads', 'Sort: loads'], ['total', 'Sort: total ms'], ['max', 'Sort: max ms'], ['rows', 'Sort: rows'], ['class', 'Sort: class']]
                    .map(([value, label]) => '<option value="' + value + '"' + (value === collectionSort ? ' selected' : '') + '>' + label + '</option>').join('')
                + '</select><span class="mmdb-toolbar-meta" data-role="collections-filter-count"></span></div>';
            if (incompleteTotal > 0) {
                collectionsPanel += noteBox('Incomplete entries are collection loads whose before-load event was captured without a matching after-load event. EAV collections are reported this way because the core dispatches only eav_collection_abstract_load_before; their query, row count and duration are unavailable, so the min total ms filter excludes them.');
            }
            collectionsPanel += '<div data-role="collections-empty" hidden><div class="mmdb-empty">No collection shapes match the current filters.</div></div>'
                + '<div data-role="collections-list">'
                + collections.map((collection) => {
                    const type = String(collection.type || 'db');
                    const kind = collectionQueryType(collection);
                    const totalMs = Number(collection.total_duration_ms || 0);
                    const maxMs = Number(collection.max_duration_ms || 0);
                    const rowsTotal = Number(collection.rows_total || 0);
                    const loads = Number(collection.loads || 0);
                    const typeLabel = type === 'eav' ? 'EAV collection' : (type === 'db' ? 'DB collection' : type + ' collection');
                    return '<article class="mmdb-item' + (Number(collection.incomplete || 0) > 0 ? ' repeated' : '') + '" data-collection-card'
                        + ' data-collection-type="' + esc(type) + '" data-collection-kind="' + esc(kind) + '"'
                        + ' data-collection-total-ms="' + esc(totalMs) + '" data-collection-max-ms="' + esc(maxMs) + '"'
                        + ' data-collection-loads="' + esc(loads) + '" data-collection-rows="' + esc(rowsTotal) + '"'
                        + ' data-collection-core="' + (collection.core ? '1' : '0') + '"'
                        + ' data-collection-class="' + esc(collection.class || '') + '">'
                        + '<div class="mmdb-item-head">' + badge(typeLabel, 'accent')
                        + badge('query: ' + kind, kind === 'unknown' ? 'warn' : '')
                        + (collection.main_table ? badge('table: ' + collection.main_table) : '')
                        + badge(String(loads) + ' load' + (loads === 1 ? '' : 's'))
                        + (rowsTotal > 0 ? badge(String(rowsTotal) + ' rows total') : '')
                        + (Number(collection.rows_max || 0) > 0 ? badge(String(collection.rows_max) + ' max rows') : '')
                        + (totalMs > 0 ? badge(fmtMs(totalMs) + ' ms total') : '')
                        + (maxMs > 0 ? badge('max ' + fmtMs(maxMs) + ' ms') : '')
                        + (Number(collection.incomplete || 0) > 0 ? badge(String(collection.incomplete) + ' incomplete', 'warn') : '') + '</div>'
                        + '<div class="mmdb-sql">' + esc(collection.class || '') + '</div>'
                        + (collection.query ? sqlBox(collection.query, 'Collection SQL') : '')
                        + '<div class="mmdb-callsite">' + esc(callsite(collection.callsite)) + '</div></article>';
                }).join('') + '</div>';
        }
        const coreOption = '<div class="mmdb-toolbar-inline">' + coreSwitch()
            + '<span class="mmdb-muted">Hide core models and collections</span></div>';
        return summary + coreOption + subtabs('models', [
            { id: 'models', label: 'Models', badge: data.models_count ?? models.length, content: modelsPanel },
            { id: 'collections', label: 'Collections', badge: data.collections_count ?? collections.length, content: collectionsPanel },
        ]);
    }

    function initModels(content) {
        const typeSelect = content.querySelector('[data-role="collections-type-filter"]');
        const kindSelect = content.querySelector('[data-role="collections-kind-filter"]');
        const minInput = content.querySelector('[data-role="collections-min-ms"]');
        const sortSelect = content.querySelector('[data-role="collections-sort"]');
        const listEl = content.querySelector('[data-role="collections-list"]');
        if (!typeSelect || !listEl) return;
        const cards = Array.from(listEl.querySelectorAll('[data-collection-card]'));
        const modelRows = Array.from(content.querySelectorAll('[data-model-core]'));
        const countEl = content.querySelector('[data-role="collections-filter-count"]');
        const emptyEl = content.querySelector('[data-role="collections-empty"]');
        const sorters = {
            loads: (a, b) => Number(b.dataset.collectionLoads || 0) - Number(a.dataset.collectionLoads || 0),
            total: (a, b) => Number(b.dataset.collectionTotalMs || 0) - Number(a.dataset.collectionTotalMs || 0),
            max: (a, b) => Number(b.dataset.collectionMaxMs || 0) - Number(a.dataset.collectionMaxMs || 0),
            rows: (a, b) => Number(b.dataset.collectionRows || 0) - Number(a.dataset.collectionRows || 0),
            class: (a, b) => String(a.dataset.collectionClass || '').localeCompare(String(b.dataset.collectionClass || '')),
        };
        const apply = () => {
            const type = typeSelect.value || 'all';
            const kind = kindSelect ? (kindSelect.value || 'all') : 'all';
            const minMs = minInput ? Math.max(0, Number(minInput.value) || 0) : 0;
            const sort = sortSelect ? (sortSelect.value || 'loads') : 'loads';
            state.collectionsTypeFilter = type;
            state.collectionsKindFilter = kind;
            state.collectionsMinMs = minMs;
            state.collectionsSort = sort;
            const sorted = cards.slice().sort(sorters[sort] || sorters.loads);
            sorted.forEach((card) => listEl.appendChild(card));
            let shown = 0;
            sorted.forEach((card) => {
                const typeMatch = type === 'all' || card.dataset.collectionType === type;
                const kindMatch = kind === 'all' || card.dataset.collectionKind === kind;
                const msMatch = Number(card.dataset.collectionTotalMs || 0) >= minMs;
                const coreMatch = !(state.hideCore && card.dataset.collectionCore === '1');
                const visible = typeMatch && kindMatch && msMatch && coreMatch;
                card.hidden = !visible;
                if (visible) shown++;
            });
            modelRows.forEach((row) => {
                row.hidden = state.hideCore && row.dataset.modelCore === '1';
            });
            if (countEl) countEl.textContent = shown + ' / ' + cards.length + ' collection shapes shown';
            if (emptyEl) emptyEl.hidden = shown > 0;
        };
        typeSelect.addEventListener('change', apply);
        if (kindSelect) kindSelect.addEventListener('change', apply);
        if (minInput) { minInput.addEventListener('input', apply); minInput.addEventListener('change', apply); }
        if (sortSelect) sortSelect.addEventListener('change', apply);
        bindCoreSwitch(content, apply);
        apply();
    }

    function renderPlatform() {
        const info = state.platform;
        if (!info) {
            if (!state.platformLoading && !state.platformError) {
                window.setTimeout(() => loadPlatform(false), 0);
            }
            let html = '';
            if (state.platformMessage) html += '<div class="mmdb-item soft"><div class="mmdb-callsite">' + esc(state.platformMessage) + '</div></div>';
            if (state.platformError) html += '<div class="mmdb-alert">' + esc(state.platformError) + '</div><div class="mmdb-detail-actions"><button type="button" class="mmdb-link-btn" data-action="reload-platform">Retry</button></div>';
            return html + '<div class="mmdb-empty">Loading platform information...</div>';
        }
        const php = info.php || {};
        const maho = info.maho || {};
        const hints = info.template_hints || {};
        const modules = Array.isArray(info.modules) ? info.modules : [];
        const stores = Array.isArray(info.stores) ? info.stores : [];
        const rewrites = Array.isArray(info.rewrites) ? info.rewrites : [];
        const cronJobs = Array.isArray(info.cron_jobs) ? info.cron_jobs : [];
        const extensions = Array.isArray(php.extensions) ? php.extensions : [];
        const anyHints = Object.keys(hints).some((key) => hints[key]);
        let tools = '<div class="mmdb-detail-actions">'
            + '<button type="button" class="mmdb-link-btn" data-tool="flush-cache">Flush cache</button>'
            + (anyHints ? '<button type="button" class="mmdb-link-btn" data-tool="template-hints-off">Disable template hints</button>'
                : '<button type="button" class="mmdb-link-btn" data-tool="template-hints-on">Enable template hints</button>')
            + '<button type="button" class="mmdb-link-btn" data-action="reload-platform">Reload platform info</button></div>';
        if (state.platformMessage) tools += '<div class="mmdb-item soft"><div class="mmdb-callsite">' + esc(state.platformMessage) + '</div></div>';
        if (state.platformError) tools += '<div class="mmdb-alert">' + esc(state.platformError) + '</div>';
        tools += '<dl class="mmdb-kv">'
            + kv('Frontend hints', hints['dev/debug/template_hints'] ? 'on' : 'off')
            + kv('Frontend block names', hints['dev/debug/template_hints_blocks'] ? 'on' : 'off')
            + kv('Admin hints', hints['dev/debug/template_hints_admin'] ? 'on' : 'off')
            + kv('Admin block names', hints['dev/debug/template_hints_blocks_admin'] ? 'on' : 'off')
            + '</dl>';
        const health = info.health && typeof info.health === 'object' ? info.health : { checks: [], summary: {} };
        const healthChecks = Array.isArray(health.checks) ? health.checks : [];
        const healthSummary = health.summary || {};
        const healthTone = Number(healthSummary.error || 0) > 0 ? 'error' : (Number(healthSummary.warning || 0) > 0 ? 'warn' : (healthChecks.length ? 'ok' : ''));
        const runtime = '<div class="mmdb-cards">'
            + card('PHP', String(php.version || ''), String(php.sapi || ''))
            + card('Maho', String(maho.version || ''), (maho.build ? 'build ' + String(maho.build) + ' / ' : '') + (maho.developer_mode ? 'developer' : 'production'))
            + card('Modules', String(info.module_count ?? modules.length), 'active')
            + card('Stores', String(info.store_count ?? stores.length), String(info.website_count ?? 0) + ' websites')
            + card('Rewrites', String(info.rewrite_count ?? rewrites.length), Number(info.rewrite_conflicts || 0) > 0 ? String(info.rewrite_conflicts) + ' conflicts' : 'no conflicts')
            + card('Cron jobs', String(info.cron_job_count ?? cronJobs.length), 'defined')
            + card('Extensions', String(info.extension_count ?? extensions.length), 'loaded')
            + card('Template hints', anyHints ? 'on' : 'off')
            + card('Health', healthChecks.length ? (Number(healthSummary.warning || 0) + ' warn / ' + Number(healthSummary.error || 0) + ' err') : 'n/a', healthChecks.length ? healthChecks.length + ' checks' : 'unavailable')
            + '</div><dl class="mmdb-kv">'
            + kv('PHP version', php.version || '') + kv('PHP SAPI', php.sapi || '')
            + kv('Memory limit', php.memory_limit || '') + kv('Max execution time', php.max_execution_time || '')
            + kv('Maho version', maho.version || '')
            + kv('Maho build', maho.build || 'unknown')
            + kv('Maho commit', maho.commit || 'unknown')
            + kv('Developer mode', maho.developer_mode ? 'yes' : 'no')
            + kv('Database backend', info.database?.backend || '')
            + kv('Cache backend', info.cache?.backend || '') + '</dl>';
        const healthPanel = healthChecks.length === 0
            ? '<div class="mmdb-empty">Health check results are unavailable.</div>'
            : '<div class="mmdb-cards">'
                + card('Checks', String(healthSummary.total ?? healthChecks.length))
                + card('OK', String(healthSummary.ok ?? 0))
                + card('Warnings', String(healthSummary.warning ?? 0))
                + card('Errors', String(healthSummary.error ?? 0))
                + '</div><table class="mmdb-table"><thead><tr><th>Check</th><th>Status</th><th>Details</th></tr></thead><tbody>'
                + healthChecks.map((check) => {
                    const sev = String(check.severity || 'ok').toLowerCase();
                    const tone = sev === 'ok' ? 'ok' : (sev === 'error' ? 'error' : 'warn');
                    const details = String(check.details || '');
                    return '<tr><td><strong>' + esc(check.check || '') + '</strong></td><td>' + badge(sev, tone) + '</td><td class="mmdb-callsite">'
                        + (details ? '<details><summary>Show details</summary><pre class="mmdb-code">' + esc(details) + '</pre></details>' : '') + '</td></tr>';
                }).join('') + '</tbody></table>';
        const modulesPanel = '<table class="mmdb-table"><thead><tr><th>Module</th><th>Version</th><th>Code pool</th><th class="num">Depends</th></tr></thead><tbody>'
            + modules.map((module) => '<tr><td><strong>' + esc(module.name || '') + '</strong></td><td>' + esc(module.version || '')
                + '</td><td>' + esc(module.code_pool || '') + '</td><td class="num">' + esc(Array.isArray(module.depends) ? module.depends.length : 0)
                + '</td></tr>').join('') + '</tbody></table>';
        const extensionsPanel = '<div class="mmdb-chips">' + extensions.map((extension) => badge(extension)).join('') + '</div>';
        const storesPanel = stores.length === 0
            ? '<div class="mmdb-empty">No store hierarchy available.</div>'
            : '<div class="mmdb-cards">'
                + card('Websites', String(info.website_count ?? 0))
                + card('Store groups', String(info.store_group_count ?? 0))
                + card('Store views', String(info.store_count ?? stores.length))
                + '</div><table class="mmdb-table"><thead><tr><th class="num">ID</th><th>Website</th><th>Group</th><th>Store view</th><th>Code</th><th>Status</th></tr></thead><tbody>'
                + stores.map((store) => '<tr><td class="num">' + esc(store.store_id ?? '') + '</td><td><strong>'
                    + esc(store.website_name || '') + '</strong> <span class="mmdb-muted">#' + esc(store.website_id ?? '') + ' '
                    + esc(store.website_code || '') + '</span></td><td>' + esc(store.group_name || '') + '</td><td>'
                    + esc(store.store_name || '') + '</td><td class="mmdb-callsite">' + esc(store.store_code || '')
                    + '</td><td>' + badge(store.store_active ? 'active' : 'inactive', store.store_active ? 'ok' : 'warn') + '</td></tr>').join('')
                + '</tbody></table>';
        const rewritesPanel = rewrites.length === 0
            ? '<div class="mmdb-empty">No class rewrites declared.</div>'
            : '<table class="mmdb-table"><thead><tr><th>Type</th><th>Alias</th><th>Original class</th><th>Rewritten by</th><th>Status</th></tr></thead><tbody>'
                + rewrites.map((rewrite) => '<tr><td>' + badge(rewrite.type || '', 'accent') + '</td><td class="mmdb-callsite">' + esc(rewrite.alias || '')
                    + '</td><td class="mmdb-callsite">' + esc(rewrite.original_class || '') + '</td><td class="mmdb-callsite">'
                    + (Array.isArray(rewrite.rewrites) ? rewrite.rewrites.map((name) => badge(name)).join(' ') : '')
                    + '</td><td>' + (rewrite.conflict ? badge('conflict', 'error') : badge('ok', 'ok')) + '</td></tr>').join('')
                + '</tbody></table>';
        const cronPanel = cronJobs.length === 0
            ? '<div class="mmdb-empty">No cron jobs defined.</div>'
            : '<table class="mmdb-table"><thead><tr><th>Job</th><th>Schedule</th><th>Module</th><th>Model</th><th>Source</th></tr></thead><tbody>'
                + cronJobs.map((job) => '<tr><td><strong>' + esc(job.name || '') + '</strong></td><td class="mmdb-callsite">'
                    + esc(job.schedule || '') + '</td><td class="mmdb-callsite">' + esc(job.module || '')
                    + '</td><td class="mmdb-callsite">' + esc(job.model || '') + '</td><td>' + badge(job.source || '', job.source === 'xml' ? 'warn' : 'accent') + '</td></tr>').join('')
                + '</tbody></table>';
        return subtabs('platform', [
            { id: 'runtime', label: 'Runtime', content: runtime },
            { id: 'health', label: 'Health', badge: healthChecks.length ? (Number(healthSummary.warning || 0) + Number(healthSummary.error || 0)) + '!' : null, content: healthPanel },
            { id: 'modules', label: 'Modules', badge: modules.length, content: modulesPanel },
            { id: 'stores', label: 'Stores', badge: stores.length, content: storesPanel },
            { id: 'rewrites', label: 'Rewrites', badge: rewrites.length, content: rewritesPanel },
            { id: 'cron', label: 'Cron jobs', badge: cronJobs.length, content: cronPanel },
            { id: 'extensions', label: 'PHP extensions', badge: extensions.length, content: extensionsPanel },
            { id: 'tools', label: 'Developer tools', content: tools },
        ]);
    }

    async function loadHistory(force) {
        if (state.historyLoading) return;
        const content = refs.content;
        if (content) {
            const methodEl = content.querySelector('[data-role="h-method"]');
            const pathEl = content.querySelector('[data-role="h-path"]');
            const issuesEl = content.querySelector('[data-role="h-issues"]');
            if (methodEl && pathEl && issuesEl) {
                state.historyFilters = { method: methodEl.value || '', path: pathEl.value || '', issues: !!issuesEl.checked, limit: state.historyFilters.limit || 50 };
            }
        }
        if (state.historyItems !== null && !force) return;
        if (!config.profilesUrl) { state.historyError = 'Profiles endpoint unavailable.'; renderContent(); return; }
        state.historyLoading = true;
        state.historyError = null;
        state.historyMessage = '';
        renderContent();
        try {
            const params = new URLSearchParams();
            params.set('limit', String(state.historyFilters.limit || 50));
            if (state.historyFilters.method) params.set('method', state.historyFilters.method);
            if (state.historyFilters.path) params.set('path', state.historyFilters.path);
            if (state.historyFilters.issues) params.set('issues', '1');
            const data = await fetchJson(config.profilesUrl + '?' + params.toString());
            state.historyItems = Array.isArray(data.profiles) ? data.profiles : [];
        } catch (error) {
            state.historyError = String(error && error.message ? error.message : error);
            state.historyItems = [];
        } finally {
            state.historyLoading = false;
            if (state.open && state.section === 'history') renderContent();
        }
    }

    function renderHistory() {
        const filters = state.historyFilters || { method: '', path: '', issues: false };
        const methods = ['', 'GET', 'POST', 'PUT', 'DELETE', 'PATCH', 'HEAD'];
        let html = '<h3>Request history</h3><div class="mmdb-toolbar-inline">'
            + '<select class="mmdb-input" data-role="h-method" aria-label="Filter history by method" style="flex:0 1 130px">'
            + methods.map((method) => '<option value="' + method + '"' + (method === filters.method ? ' selected' : '') + '>' + (method || 'All methods') + '</option>').join('')
            + '</select><input class="mmdb-input" data-role="h-path" type="search" placeholder="Filter path..." value="' + esc(filters.path || '') + '" aria-label="Filter history by path">'
            + '<label class="mmdb-callsite" style="display:inline-flex;align-items:center;gap:5px"><input type="checkbox" data-role="h-issues"' + (filters.issues ? ' checked' : '') + '> only with findings</label>'
            + '<button type="button" class="mmdb-link-btn" data-action="history-reload">Apply</button>'
            + '<label class="mmdb-core-switch" title="Keep captured request profiles in History across requests"><input type="checkbox" data-role="history-persistent"'
            + (state.persistentHistory ? ' checked' : '') + (state.historyClearing ? ' disabled' : '') + '><span>Persistent history</span></label>'
            + '<button type="button" class="mmdb-link-btn mmdb-danger-btn" data-action="history-clear"'
            + (state.historyClearing ? ' disabled' : '') + '>Clear history</button></div>';
        if (!state.historyItems && !state.historyLoading && !state.historyError) window.setTimeout(() => loadHistory(false), 0);
        if (state.historyError) html += '<div class="mmdb-alert">' + esc(state.historyError) + '</div>';
        if (state.historyMessage) html += noteBox(state.historyMessage);
        const items = Array.isArray(state.historyItems) ? state.historyItems : [];
        if (state.historyLoading) html += noteBox('Loading retained requests...');
        if (items.length === 0) return html + '<div class="mmdb-empty">No retained requests match these filters.</div>';
        html += '<h3>Retained requests (' + items.length + ')</h3><table class="mmdb-table"><thead><tr><th>Time</th><th>Method</th><th>Path</th><th class="num">Status</th><th class="num">Duration</th><th class="num">Queries</th><th class="num">Findings</th><th></th></tr></thead><tbody>'
            + items.map((item) => '<tr><td class="mmdb-callsite">' + esc(formatClock(item.captured_at || '')) + '</td><td>' + badge(item.method || '', 'accent')
                + '</td><td class="mmdb-callsite">' + esc(item.path || '') + '</td><td class="num">' + esc(item.status_code || 0)
                + '</td><td class="num">' + esc(fmtMs(item.duration_ms)) + ' ms</td><td class="num">' + esc(item.queries || 0)
                + '</td><td class="num">' + esc(item.findings || 0) + '</td><td><button type="button" class="mmdb-link-btn" data-history-id="'
                + esc(item.id) + '">' + (item.id === state.currentId ? 'Current' : 'Open') + '</button></td></tr>').join('')
            + '</tbody></table>' + noteBox('Only retained profiles are shown. Clear history deletes all retained profiles; automatic retention still runs with the debugbar:prune CLI fallback.');
        return html;
    }

    function initHistory(content) {
        const box = content.querySelector('[data-role="history-persistent"]');
        if (!box) {
            return;
        }
        box.addEventListener('change', () => {
            setPersistentHistory(box.checked);
        });
    }

    async function setPersistentHistory(enabled) {
        if (state.historyClearing) {
            return;
        }
        const tokens = config.actionTokens && typeof config.actionTokens === 'object' ? config.actionTokens : {};
        const action = enabled ? 'persistent-history-on' : 'persistent-history-off';
        const token = tokens[action];
        if (!config.toolsBaseUrl || !state.currentId || !token) {
            state.historyError = 'Persistent history action unavailable.';
            renderContent();
            return;
        }
        state.historyClearing = true;
        state.historyError = null;
        state.historyMessage = enabled ? 'Enabling persistent history...' : 'Disabling persistent history...';
        renderContent();
        try {
            const url = config.toolsBaseUrl + encodeURIComponent(action) + '/' + encodeURIComponent(state.currentId) + '/' + encodeURIComponent(token) + '/';
            const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
            let data = null;
            try {
                data = await response.json();
            } catch (error) {
            }
            if (!response.ok) {
                throw new Error(data && data.error ? String(data.error) : 'HTTP ' + response.status);
            }
            state.persistentHistory = enabled;
            config.persistentHistory = enabled;
            state.historyMessage = data && data.message ? String(data.message) : (enabled ? 'Persistent history enabled.' : 'Persistent history disabled.');
        } catch (error) {
            state.historyMessage = '';
            state.historyError = String(error && error.message ? error.message : error);
        } finally {
            state.historyClearing = false;
            if (state.open && state.section === 'history') {
                renderContent();
            }
        }
    }

    async function clearHistory() {
        if (state.historyClearing) {
            return;
        }
        const tokens = config.actionTokens && typeof config.actionTokens === 'object' ? config.actionTokens : {};
        const token = tokens['clear-history'];
        if (!config.toolsBaseUrl || !state.currentId || !token) {
            state.historyError = 'Clear history action unavailable.';
            renderContent();
            return;
        }
        if (typeof window.confirm === 'function' && !window.confirm('Clear all retained request profiles?')) {
            return;
        }
        state.historyClearing = true;
        state.historyError = null;
        state.historyMessage = 'Clearing history...';
        renderContent();
        try {
            const url = config.toolsBaseUrl + encodeURIComponent('clear-history') + '/' + encodeURIComponent(state.currentId) + '/' + encodeURIComponent(token) + '/';
            const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
            let data = null;
            try {
                data = await response.json();
            } catch (error) {
            }
            if (!response.ok) {
                throw new Error(data && data.error ? String(data.error) : 'HTTP ' + response.status);
            }
            state.historyItems = [];
            state.profiles = [];
            state.profilesLoaded = true;
            state.profilesError = null;
            state.historyMessage = data && data.message ? String(data.message) : 'History cleared.';
        } catch (error) {
            state.historyMessage = '';
            state.historyError = String(error && error.message ? error.message : error);
        } finally {
            state.historyClearing = false;
            updateProfileSelect();
            if (state.open && state.section === 'history') {
                renderContent();
            }
        }
    }

    async function loadPlatform(force) {
        if (state.platformLoading) {
            if (force) state.platformReloadPending = true;
            return;
        }
        if (state.platform && !force) return;
        if (!config.platformUrl) { state.platformError = 'Platform endpoint unavailable.'; renderContent(); return; }
        state.platformLoading = true;
        state.platformError = null;
        renderContent();
        try {
            state.platform = await fetchJson(config.platformUrl);
        } catch (error) {
            state.platformError = String(error && error.message ? error.message : error);
        } finally {
            state.platformLoading = false;
            if (state.open && state.section === 'platform') renderContent();
            if (state.platformReloadPending) {
                state.platformReloadPending = false;
                loadPlatform(true);
            }
        }
    }

    async function runDeveloperTool(action) {
        const tokens = config.actionTokens && typeof config.actionTokens === 'object' ? config.actionTokens : {};
        const token = tokens[action];
        if (!token) { state.platformError = 'Action token unavailable.'; renderContent(); return; }
        if (state.platformLoading) return;
        state.platformLoading = true;
        state.platformError = null;
        state.platformMessage = 'Running ' + action + '...';
        renderContent();
        try {
            const url = (config.toolsBaseUrl || '') + encodeURIComponent(action) + '/' + encodeURIComponent(state.currentId) + '/' + encodeURIComponent(String(token)) + '/';
            const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
            let data = null;
            try { data = await response.json(); } catch (error) {}
            if (!response.ok) throw new Error(data && data.error ? String(data.error) : 'HTTP ' + response.status);
            state.platformMessage = data && data.message ? String(data.message) : 'Done.';
            state.platform = null;
        } catch (error) {
            state.platformMessage = '';
            state.platformError = String(error && error.message ? error.message : error);
        } finally {
            state.platformLoading = false;
            if (state.open && state.section === 'platform') renderContent();
        }
    }

    function toggleEmailPreview(button) {
        const index = Number(button.getAttribute('data-email-preview'));
        const profile = state.profile;
        const items = profile && profile.emails && Array.isArray(profile.emails.items) ? profile.emails.items : [];
        const email = items[index];
        const container = refs.content.querySelector('[data-email-frame="' + index + '"]');
        if (!email || !container) return;
        if (container.firstChild) {
            container.innerHTML = '';
            button.textContent = 'Preview rendered email';
            return;
        }
        const frame = document.createElement('iframe');
        frame.className = 'mmdb-email-frame';
        frame.setAttribute('sandbox', '');
        frame.setAttribute('title', 'Email preview');
        frame.srcdoc = String(email.body || '');
        container.appendChild(frame);
        container.scrollIntoView({ block: 'nearest' });
        button.textContent = 'Hide email preview';
    }

    function renderCache(profile) {
        const cache = profile.cache || {};
        const items = Array.isArray(cache.items) ? cache.items : [];
        const profilerOps = Array.isArray(cache.profiler_operations) ? cache.profiler_operations : [];
        const types = Array.isArray(cache.types) ? cache.types : [];
        const reads = Number(cache.reads || 0);
        const summary = '<div class="mmdb-cards">'
            + card('Operations', String(cache.count ?? 0), cache.source === 'collector' ? 'per-key operations' : 'Profiler timers')
            + card('Time', fmtMs(cache.total_duration_ms) + ' ms')
            + card('Hits', String(cache.hits ?? 0))
            + card('Misses', String(cache.misses ?? 0), reads ? Math.round(Number(cache.miss_rate || 0) * 100) + '% miss' : '')
            + card('Writes', String(cache.writes ?? 0))
            + card('Removals', String(cache.deletes ?? 0))
            + '</div>';

        let operations = '';
        if (cache.source === 'profiler_timers') {
            operations += '<div class="mmdb-item soft"><div class="mmdb-item-head">' + badge('per-key capture inactive', 'warn') + '</div>'
                + '<div class="mmdb-callsite">To show per-key operations in this tab, add the following rewrite inside the existing <code>&lt;global&gt;</code> node of <code>app/etc/local.xml</code>, then clear the cache:</div>'
                + codeBox('<models>\n    <core>\n        <rewrite>\n            <cache>MM_DebugBar_Model_Cache</cache>\n        </rewrite>\n    </core>\n</models>', 'app/etc/local.xml (inside <global>)')
                + '<div class="mmdb-callsite">This rewrite must be declared in <code>app/etc/local.xml</code> because <code>core/cache</code> is resolved before module configuration is loaded. Without it the Operations tab falls back to aggregate Profiler timers below.</div></div>';
        } else if (cache.note) {
            operations += noteBox(cache.note);
        }
        if (cache.source === 'profiler_timers') {
            operations += profilerOps.length === 0 ? '<div class="mmdb-empty">No cache timers recorded.</div>'
                : '<table class="mmdb-table"><thead><tr><th>Operation</th><th class="num">Count</th><th class="num">Total ms</th></tr></thead><tbody>'
                    + profilerOps.map((op) => '<tr><td>cache.' + esc(op.operation || '') + '</td><td class="num">' + esc(op.count ?? 0)
                        + '</td><td class="num">' + esc(fmtMs(op.total_duration_ms)) + '</td></tr>').join('') + '</tbody></table>';
        }
        if (items.length > 0) {
            const opCounts = {};
            items.forEach((item) => { const op = String(item.operation || ''); opCounts[op] = (opCounts[op] || 0) + 1; });
            const opOptions = ['all', ...Object.keys(opCounts).sort()];
            if (!opOptions.includes(state.cacheFilter)) state.cacheFilter = 'all';
            const tagCounts = {};
            items.forEach((item) => (Array.isArray(item.tags) ? item.tags : []).forEach((tag) => { tagCounts[tag] = (tagCounts[tag] || 0) + 1; }));
            const tagOptions = ['all', ...Object.keys(tagCounts).sort()];
            if (!tagOptions.includes(state.cacheTagFilter)) state.cacheTagFilter = 'all';
            operations += '<div class="mmdb-toolbar-inline">'
                + '<select class="mmdb-input" data-role="cache-filter" aria-label="Filter cache operations" style="flex:0 1 190px">'
                + opOptions.map((op) => '<option value="' + esc(op) + '"' + (op === state.cacheFilter ? ' selected' : '') + '>'
                    + (op === 'all' ? 'All operations' : esc(op)) + (op !== 'all' ? ' (' + esc(opCounts[op]) + ')' : ' (' + items.length + ')')
                    + '</option>').join('')
                + '</select>'
                + '<select class="mmdb-input" data-role="cache-tag-filter" aria-label="Filter cache operations by tag" style="flex:0 1 190px">'
                + tagOptions.map((tag) => '<option value="' + esc(tag) + '"' + (tag === state.cacheTagFilter ? ' selected' : '') + '>'
                    + (tag === 'all' ? 'All tags' : 'tag: ' + esc(tag)) + (tag !== 'all' ? ' (' + esc(tagCounts[tag]) + ')' : '')
                    + '</option>').join('')
                + '</select>'
                + '<label class="mmdb-callsite" style="display:inline-flex;align-items:center;gap:4px">min ms <input class="mmdb-input" type="number" min="0" step="0.5" value="' + esc(state.cacheMinMs || 0) + '" data-role="cache-min-ms" style="flex:0 1 80px;width:80px"></label>'
                + coreSwitch()
                + '<span class="mmdb-toolbar-meta" data-role="cache-filter-count"></span></div>';
            operations += '<table class="mmdb-table"><thead><tr><th>Operation</th><th>Key</th><th>Tags</th><th class="num">TTL</th><th class="num">Time</th><th>Source</th></tr></thead><tbody>'
                + items.slice(0, 300).map((item) => {
                    const hitClass = item.hit === true ? 'ok' : (item.hit === false ? 'warn' : '');
                    const hasTags = Array.isArray(item.tags) && item.tags.length;
                    const tags = hasTags ? item.tags.map((tag) => badge('tag: ' + tag)).join(' ')
                        : (['load', 'test', 'remove'].includes(item.operation) ? '<span class="mmdb-muted">n/a on read</span>' : '');
                    const ttl = item.lifetime !== null && item.lifetime !== undefined
                        ? esc(String(item.lifetime) + 's') + (item.lifetime_inherited ? ' <span class="mmdb-muted">default</span>' : '')
                        : '<span class="mmdb-muted">n/a on read</span>';
                    return '<tr data-cache-op="' + esc(item.operation || '') + '" data-cache-ms="' + esc(Number(item.duration_ms || 0)) + '" data-cache-core="' + (item.core ? '1' : '0') + '" data-cache-tags="' + esc(JSON.stringify(Array.isArray(item.tags) ? item.tags : [])) + '"><td>' + badge(item.operation || '', hitClass)
                        + (item.hit === true ? ' ' + badge('hit', 'ok') : (item.hit === false ? ' ' + badge('miss', 'warn') : '')) + '</td>'
                        + '<td class="mmdb-sql">' + esc(item.key || '') + '</td><td>' + tags + '</td>'
                        + '<td class="num">' + ttl + '</td>'
                        + '<td class="num">' + esc(fmtMs(item.duration_ms)) + ' ms</td>'
                        + '<td class="mmdb-callsite">' + esc(callsite(item.callsite)) + '</td></tr>';
                }).join('') + '</tbody></table>'
                + '<div class="mmdb-muted" style="margin-top:6px;font-size:10px">Tags and TTL on reads come from cache item tag metadata and a sidecar metadata entry stored on writes. Entries warmed before the module or during bootstrap may still show n/a on read. Default means the inherited global/cache lifetime.</div>'
                + (items.length > 300 ? noteBox((items.length - 300) + ' more cache operations not shown. Narrow with MCP.') : '')
                + (Number(cache.omitted || 0) > 0 ? noteBox(String(cache.omitted) + ' cache operations omitted at capture time.') : '');
        } else if (cache.source !== 'profiler_timers') {
            operations += '<div class="mmdb-empty">No cache operations captured.</div>';
        }

        const typesPanel = types.length === 0 ? '<div class="mmdb-empty">Cache types not available.</div>'
            : '<table class="mmdb-table"><thead><tr><th>Type</th><th>Label</th><th>Tags</th><th>Status</th></tr></thead><tbody>'
                + types.map((type) => '<tr><td><strong>' + esc(type.code || '') + '</strong></td><td>' + esc(type.label || '')
                    + '<div class="mmdb-muted">' + esc(type.description || '') + '</div></td><td class="mmdb-callsite">' + esc(type.tags || '')
                    + '</td><td>' + (type.status ? badge('enabled', 'ok') : badge('disabled', 'warn')) + '</td></tr>').join('')
                + '</tbody></table>';

        const cacheConfig = cache.config && typeof cache.config === 'object' ? cache.config : {};
        const backendPanel = '<dl class="mmdb-kv">'
            + kv('Adapter class', cache.adapter_class || 'n/a')
            + kv('Backend', cacheConfig.backend || 'file')
            + kv('Lifetime', (cacheConfig.lifetime || '7200') + 's')
            + kv('Prefix', cacheConfig.id_prefix || cacheConfig.prefix || 'auto (hash of etc dir)')
            + kv('Cache dir', cache.cache_dir || '')
            + '</dl>'
            + '<h3>Backend options</h3>' + codeBox(prettyJson(cacheConfig.backend_options || {}), 'backend_options')
            + '<h3>Effective global/cache configuration</h3>' + codeBox(prettyJson(cacheConfig), 'global/cache');

        return summary + subtabs('cache', [
            { id: 'operations', label: 'Operations', badge: cache.count ?? items.length, content: operations },
            { id: 'types', label: 'Cache types', badge: types.length, content: typesPanel },
            { id: 'backend', label: 'Backend', content: backendPanel },
        ]);
    }

    function initCache(content) {
        const select = content.querySelector('[data-role="cache-filter"]');
        const tagSelect = content.querySelector('[data-role="cache-tag-filter"]');
        const minInput = content.querySelector('[data-role="cache-min-ms"]');
        if (!select) return;
        const rows = Array.from(content.querySelectorAll('[data-cache-op]'));
        const countEl = content.querySelector('[data-role="cache-filter-count"]');
        const apply = () => {
            const opValue = select.value || 'all';
            const tagValue = tagSelect ? (tagSelect.value || 'all') : 'all';
            const minMs = minInput ? Math.max(0, Number(minInput.value) || 0) : 0;
            state.cacheFilter = opValue;
            state.cacheTagFilter = tagValue;
            state.cacheMinMs = minMs;
            let shown = 0;
            rows.forEach((row) => {
                let rowTags = [];
                try { rowTags = JSON.parse(row.getAttribute('data-cache-tags') || '[]'); } catch (error) {}
                const opMatch = opValue === 'all' || row.getAttribute('data-cache-op') === opValue;
                const tagMatch = tagValue === 'all' || (Array.isArray(rowTags) && rowTags.includes(tagValue));
                const msMatch = Number(row.getAttribute('data-cache-ms') || 0) >= minMs;
                const coreMatch = !(state.hideCore && row.getAttribute('data-cache-core') === '1');
                row.hidden = !(opMatch && tagMatch && msMatch && coreMatch);
                if (!row.hidden) shown++;
            });
            if (countEl) countEl.textContent = shown + ' / ' + rows.length + ' operations shown';
        };
        select.addEventListener('change', apply);
        if (tagSelect) tagSelect.addEventListener('change', apply);
        if (minInput) { minInput.addEventListener('input', apply); minInput.addEventListener('change', apply); }
        bindCoreSwitch(content, apply);
        apply();
    }

    function renderSession(profile) {
        const session = profile.session || {};
        const sessions = Array.isArray(session.sessions) ? session.sessions : [];
        const backend = session.backend || {};
        const saveMethod = String(backend.save_method || 'files');
        const handler = String(backend.handler || '');
        const handlerShort = handler ? handler.split('\\').pop() : '';

        let storagePanel = '<div class="mmdb-cards">'
            + card('Backend', saveMethod, handlerShort)
            + card('Frontend lifetime', fmtSeconds(backend.frontend_lifetime), String(backend.frontend_lifetime ?? 0) + ' s')
            + card('Admin lifetime', fmtSeconds(backend.admin_lifetime), String(backend.admin_lifetime ?? 0) + ' s')
            + card('Lazy start', backend.lazy_start ? 'on' : 'off', 'web/session/lazy')
            + '</div><dl class="mmdb-kv">'
            + kv('Handler', handler || '[unknown]')
            + kv('Sessions instantiated', String(sessions.length));
        if (saveMethod === 'redis') {
            storagePanel += kv('Redis DSN', backend.redis_dsn || '[not configured]')
                + kv('Key prefix', backend.key_prefix || '[bare keys]');
        } else {
            storagePanel += kv('Save path', backend.save_path || '');
        }
        storagePanel += '</dl>';

        const sessionsPanel = sessions.length === 0
            ? '<div class="mmdb-empty">No session singleton was instantiated for this request.</div>'
            : sessions.map((entry) => {
                const validate = entry.validate || {};
                const cookie = entry.cookie || {};
                const messages = Array.isArray(entry.messages) ? entry.messages : [];
                const lifetime = entry.session_lifetime ?? cookie.lifetime ?? entry.cookie_lifetime ?? 0;
                const validation = 'remote_addr=' + (validate.remote_addr ? 'on' : 'off')
                    + ', http_via=' + (validate.http_via ? 'on' : 'off')
                    + ', x_forwarded_for=' + (validate.x_forwarded_for ? 'on' : 'off')
                    + ', user_agent=' + (validate.user_agent ? 'on' : 'off');
                const cookieText = 'domain=' + (cookie.domain || '[host only]')
                    + ', path=' + (cookie.path || '/')
                    + ', lifetime=' + fmtSeconds(cookie.lifetime ?? entry.cookie_lifetime)
                    + ', ' + (cookie.secure ? 'Secure' : 'not Secure')
                    + ', ' + (cookie.httponly ? 'HttpOnly' : 'not HttpOnly')
                    + ', SameSite=' + (cookie.samesite || '[unset]');
                const target = entry.storage_target !== undefined && entry.storage_target !== ''
                    ? entry.storage_target : '[bare keys]';
                return '<article class="mmdb-item">'
                    + '<div class="mmdb-item-head">' + badge(entry.alias || '', 'accent')
                    + badge(entry.session_name || 'no session')
                    + badge('cookie ' + String(entry.cookie_lifetime ?? 0) + 's') + '</div>'
                    + '<dl class="mmdb-kv">'
                    + kv('Class', entry.class || '')
                    + kv('Session id', entry.session_id || '[not set]')
                    + kv('Session lifetime', fmtSeconds(lifetime) + ' (' + String(lifetime) + ' s)')
                    + kv('Storage target', target)
                    + kv('Cookie', cookieText)
                    + kv('Session data', String(entry.data_keys ?? 0) + ' top-level keys, ' + messages.length + ' messages')
                    + kv('Validation', validation)
                    + '</dl>'
                    + '<details><summary>Messages (' + messages.length + ')</summary>'
                    + codeBox(prettyJson(messages), 'Messages') + '</details>'
                    + '<details><summary>Session data</summary>'
                    + codeBox(prettyJson(entry.data || {}), 'Data') + '</details>'
                    + '</article>';
            }).join('');

        return subtabs('session', [
            { id: 'sessions', label: 'Sessions', badge: sessions.length, content: sessionsPanel },
            { id: 'storage', label: 'Storage', badge: saveMethod, content: storagePanel },
        ]);
    }

    function renderLogs(profile) {
        const exceptions = profile.exceptions || {};
        const logs = profile.logs || {};
        const exceptionItems = Array.isArray(exceptions.items) ? exceptions.items : [];
        const logItems = Array.isArray(logs.items) ? logs.items : [];

        let html = '<h3>Exceptions (' + String(exceptions.count ?? exceptionItems.length) + ')</h3>';
        if (exceptionItems.length === 0) {
            html += '<div class="mmdb-empty">No uncaught exceptions recorded.</div>';
        } else {
            html += exceptionItems.map((exception) => {
                const trace = Array.isArray(exception.trace) ? exception.trace : [];
                return '<article class="mmdb-item error">'
                    + '<div class="mmdb-item-head">' + badge(exception.class || 'Exception', 'error')
                    + badge(String(exception.file || '') + ':' + String(exception.line ?? 0)) + '</div>'
                    + '<div class="mmdb-sql">' + esc(exception.message || '') + '</div>'
                    + '<details><summary>Stack trace (' + trace.length + ')</summary>'
                    + codeBox(trace.map((frame) => String(frame.file || '') + ':' + String(frame.line ?? 0) + '  ' + String(frame.function || '')).join('\n'), 'Stack trace')
                    + '</details></article>';
            }).join('');
        }

        html += '<h3>Log records (' + String(logs.count ?? logItems.length) + ')</h3>';
        if (logItems.length === 0) {
            html += '<div class="mmdb-empty">No log records during this request.</div>';
        } else {
            html += logItems.slice(0, 250).map((log) => {
                const level = String(log.level || '').toUpperCase();
                const isError = ['ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'].includes(level) || Number(log.level_value || 0) >= 400;
                return '<article class="mmdb-item' + (isError ? ' error' : '') + '">'
                    + '<div class="mmdb-item-head">' + badge(log.level || '', isError ? 'error' : '')
                    + badge(log.file || 'log') + '</div>'
                    + codeBox(log.message || '', 'Message')
                    + '<div class="mmdb-callsite">' + esc(callsite(log.callsite)) + '</div>'
                    + '</article>';
            }).join('');
        }
        if (Number(logs.omitted || 0) > 0) {
            html += noteBox(String(logs.omitted) + ' log records omitted at capture time.');
        }
        return html;
    }

    function renderEmail(profile) {
        const emails = profile.emails || {};
        const items = Array.isArray(emails.items) ? emails.items : [];
        if (items.length === 0) {
            return '<div class="mmdb-empty">No transactional emails were dispatched.</div>';
        }
        let html = '<h3>Emails (' + items.length + ' / ' + String(emails.count ?? items.length) + ')</h3>';
        html += items.map((email, index) => {
            const body = String(email.body || '');
            return '<article class="mmdb-item">'
                + '<div class="mmdb-item-head">'
                + badge(email.template_code || ('template #' + String(email.template_id ?? '?')), 'accent')
                + badge(email.is_plain ? 'plain' : 'html')
                + (email.store_id ? badge('store ' + String(email.store_id)) : '')
                + (body ? badge(String(body.length) + ' body chars') : '')
                + (email.body_truncated ? badge('body truncated', 'warn') : '')
                + '</div>'
                + '<dl class="mmdb-kv">'
                + kv('Subject', email.subject || '')
                + kv('Recipient', email.recipient || '')
                + kv('Sender', String(email.sender_name || '') + ' <' + String(email.sender_email || '') + '>')
                + '</dl>'
                + '<h3>Variables</h3>' + codeBox(prettyJson(email.variables || {}), 'Variables')
                + '<h3>Headers</h3>' + codeBox(prettyJson(email.headers || {}), 'Headers')
                + (body ? '<h3>Body</h3>' + codeBox(body, 'Body')
                    + (!email.is_plain ? '<div class="mmdb-detail-actions"><button type="button" class="mmdb-link-btn" data-email-preview="' + index + '">Preview rendered email</button></div>' : '')
                    + '<div data-email-frame="' + index + '"></div>' : '<div class="mmdb-empty">Email body was not captured.</div>')
                + '</article>';
        }).join('');
        return html;
    }

    function allCommands() {
        const commands = SECTIONS
            .filter((section) => !state.profile || sectionAvailable(section.id, state.profile))
            .map((section) => ({
                id: 'section:' + section.id,
                label: 'Go to ' + section.label,
                hint: 'Section',
                icon: section.icon,
            }));
        commands.push(
            { id: 'copy-id', label: 'Copy profile ID', hint: 'Copy', icon: 'copy' },
            { id: 'copy-url', label: 'Copy profile URL', hint: 'Copy', icon: 'copy' },
            { id: 'reload-page', label: 'Reload page', hint: 'Reload', icon: 'refresh' },
            { id: 'reload-profile', label: 'Reload profile data', hint: 'Reload', icon: 'refresh' },
            { id: 'reload-profiles', label: 'Reload recent requests', hint: 'Reload', icon: 'refresh' },
            { id: 'theme', label: 'Toggle light/dark theme', hint: 'Theme', icon: 'sun' },
            { id: 'close', label: 'Close inspector', hint: 'Close', icon: 'x' }
        );
        return commands;
    }

    function openPalette() {
        if (!state.open) {
            openWorkspace(state.section);
        }
        state.paletteOpen = true;
        state.paletteIndex = 0;
        refs.paletteOverlay.hidden = false;
        refs.paletteInput.value = '';
        buildPalette('');
        window.setTimeout(() => refs.paletteInput.focus(), 0);
    }

    function closePalette() {
        if (!state.paletteOpen) {
            return;
        }
        state.paletteOpen = false;
        refs.paletteOverlay.hidden = true;
    }

    function buildPalette(query) {
        const term = String(query || '').trim().toLowerCase();
        const commands = allCommands().filter((command) =>
            !term || (command.label + ' ' + command.hint).toLowerCase().includes(term)
        );
        state.paletteCommands = commands;
        if (state.paletteIndex >= commands.length) {
            state.paletteIndex = Math.max(0, commands.length - 1);
        }
        if (commands.length === 0) {
            refs.paletteList.innerHTML = '<div class="mmdb-palette-empty">No matching commands.</div>';
            return;
        }
        refs.paletteList.innerHTML = commands.map((command, index) =>
            '<button type="button" class="mmdb-palette-item' + (index === state.paletteIndex ? ' active' : '')
            + '" data-command="' + esc(command.id) + '" data-index="' + index + '">'
            + icon(command.icon)
            + '<span>' + esc(command.label) + '</span>'
            + '<span class="hint">' + esc(command.hint) + '</span>'
            + '</button>'
        ).join('');
    }

    function runCommand(command) {
        closePalette();
        if (command.startsWith('section:')) {
            setSection(command.slice(8));
            return;
        }
        switch (command) {
            case 'copy-id':
                copyId();
                break;
            case 'copy-url':
                copyText(profileUrlFor(state.currentId), null);
                break;
            case 'reload-page':
                reloadPage();
                break;
            case 'reload-profile':
                reloadCurrentProfile();
                break;
            case 'reload-profiles':
                loadProfiles(true);
                break;
            case 'reload-platform':
                loadPlatform(true);
                break;
            case 'history-reload':
                loadHistory(true);
                break;
            case 'theme':
                toggleTheme();
                break;
            case 'close':
                closeWorkspace();
                break;
            default:
                break;
        }
    }

    async function copyText(text, button) {
        let copied = false;
        try {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                await navigator.clipboard.writeText(text);
                copied = true;
            }
        } catch (error) {
        }
        if (!copied) {
            try {
                const area = document.createElement('textarea');
                area.value = text;
                area.style.position = 'fixed';
                area.style.opacity = '0';
                document.body.appendChild(area);
                area.select();
                copied = document.execCommand('copy');
                area.remove();
            } catch (error) {
            }
        }
        if (button) {
            const previous = button.textContent;
            button.textContent = copied ? 'Copied' : 'Copy failed';
            window.setTimeout(() => {
                button.textContent = previous;
            }, 1200);
        }
        return copied;
    }

    function copyId() {
        const id = state.currentId;
        if (!id) {
            return;
        }
        copyText(id, null).then((copied) => {
            if (copied && state.currentId === id && refs.sideProfile) {
                refs.sideProfile.textContent = 'Copied';
                window.setTimeout(() => {
                    if (state.currentId === id && state.profile) {
                        refs.sideProfile.textContent = shortId(id);
                    }
                }, 1000);
            }
        });
    }

    function icon(name, className) {
        const body = ICONS[name] || '';
        return '<svg' + (className ? ' class="' + esc(className) + '"' : '')
            + ' viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"'
            + ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + body + '</svg>';
    }

    function esc(value) {
        const text = value === null || value === undefined ? '' : String(value);
        return text.replace(/[&<>"']/g, (character) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;',
        }[character]));
    }

    function shortId(id) {
        return String(id || '').slice(0, 8);
    }

    function fmtMs(value) {
        const number = Number(value) || 0;
        if (Math.abs(number) >= 100) {
            return number.toFixed(0);
        }
        if (Math.abs(number) >= 10) {
            return number.toFixed(1);
        }
        return number.toFixed(2);
    }

    function fmtBytes(value) {
        let number = Number(value) || 0;
        const units = ['B', 'KB', 'MB', 'GB'];
        let index = 0;
        while (number >= 1024 && index < units.length - 1) {
            number /= 1024;
            index++;
        }
        return (index === 0 ? number.toFixed(0) : number.toFixed(1)) + ' ' + units[index];
    }

    function formatPlanCell(value) {
        if (value === null || value === undefined) {
            return 'NULL';
        }
        if (typeof value === 'boolean') {
            return value ? 'true' : 'false';
        }
        if (typeof value === 'object') {
            return prettyJson(value);
        }
        return String(value);
    }

    function fmtSeconds(value) {
        const seconds = Math.max(0, Math.round(Number(value) || 0));
        if (seconds >= 86400) {
            return String(Number((seconds / 86400).toFixed(1))) + ' d';
        }
        if (seconds >= 3600) {
            return String(Number((seconds / 3600).toFixed(1))) + ' h';
        }
        if (seconds >= 60) {
            return String(Number((seconds / 60).toFixed(1))) + ' min';
        }
        return seconds + ' s';
    }

    function prettyJson(value) {
        try {
            const text = JSON.stringify(value, null, 2);
            return text === undefined ? '' : text;
        } catch (error) {
            return String(value);
        }
    }

    function truncate(value, max) {
        const text = String(value || '');
        return text.length > max ? text.slice(0, max) : text;
    }

    function userLabel(user) {
        if (!user || !user.type || user.type === 'guest') {
            return 'guest';
        }
        if (user.type === 'admin') {
            return 'admin ' + String(user.username || '') + (user.id ? ' (#' + String(user.id) + ')' : '');
        }
        return String(user.type) + (user.id ? ' (#' + String(user.id) + ')' : '');
    }

    function callsite(frames) {
        if (!Array.isArray(frames) || frames.length === 0) {
            return '';
        }
        return frames.map((frame) => String(frame && frame.file ? frame.file : '?') + ':' + String(frame && frame.line ? frame.line : 0)).join('  ');
    }

    function card(label, value, sub) {
        return '<div class="mmdb-card"><div class="label">' + esc(label) + '</div><div class="value">'
            + esc(value) + '</div>' + (sub ? '<div class="sub">' + esc(sub) + '</div>' : '') + '</div>';
    }

    function kv(label, value) {
        return '<dt>' + esc(label) + '</dt><dd>' + esc(value) + '</dd>';
    }

    function badge(text, tone) {
        return '<span class="mmdb-badge' + (tone ? ' ' + esc(tone) : '') + '">' + esc(text) + '</span>';
    }

    function noteBox(text) {
        return '<div class="mmdb-item soft"><div class="mmdb-callsite">' + esc(text) + '</div></div>';
    }

    function codeBox(text, label) {
        return '<div class="mmdb-codebox"><div class="mmdb-codebox-head">'
            + '<span class="mmdb-codebox-label">' + esc(label || '') + '</span>'
            + '<button type="button" class="mmdb-copy-btn" data-copy="1">Copy</button></div>'
            + '<pre class="mmdb-code">' + esc(text || '') + '</pre></div>';
    }

    function sqlBox(sql, label) {
        return '<div class="mmdb-codebox"><div class="mmdb-codebox-head">'
            + '<span class="mmdb-codebox-label">' + esc(label || 'SQL') + '</span>'
            + '<button type="button" class="mmdb-copy-btn" data-copy="1">Copy</button></div>'
            + '<pre class="mmdb-code">' + highlightSql(sql || '') + '</pre></div>';
    }

    function highlightSql(sql) {
        const text = String(sql || '');
        const pattern = /('(?:[^'\\]|\\.|'')*'|"(?:[^"\\]|\\.)*"|--[^\n]*|\/\*[\s\S]*?\*\/|\b[A-Za-z_][A-Za-z0-9_]*\b|\b\d+(?:\.\d+)?\b)/g;
        let out = '';
        let last = 0;
        let match;
        while ((match = pattern.exec(text)) !== null) {
            out += esc(text.slice(last, match.index));
            const token = match[0];
            let cls = '';
            if (token.startsWith("'") || token.startsWith('"')) {
                cls = 'tok-str';
            } else if (token.startsWith('--') || token.startsWith('/*')) {
                cls = 'tok-comment';
            } else if (/^\d/.test(token)) {
                cls = 'tok-num';
            } else if (SQL_KEYWORDS.has(token.toUpperCase())) {
                cls = 'tok-kw';
            }
            out += cls ? '<span class="' + cls + '">' + esc(token) + '</span>' : esc(token);
            last = match.index + token.length;
        }
        out += esc(text.slice(last));
        return out;
    }

    applyPlacement(initialPlacement(), false);
    applySidebarState();
    updateThemeButton();
    updateLauncher();
    updateTopbar();
    updateSidebar();
    updateProfileSelect();
    const reopenAfterReload = consumeReloadReopen();
    if (reopenAfterReload) {
        if (typeof reopenAfterReload.section === 'string' && SECTIONS.some((section) => section.id === reopenAfterReload.section)) {
            state.section = reopenAfterReload.section;
        }
        if (reopenAfterReload.subTabs && typeof reopenAfterReload.subTabs === 'object' && !Array.isArray(reopenAfterReload.subTabs)) {
            state.subTabs = reopenAfterReload.subTabs;
        }
    }
    loadInitialProfile().then(() => {
        if (reopenAfterReload) {
            openWorkspace(state.section || 'overview');
        }
    });
})();
