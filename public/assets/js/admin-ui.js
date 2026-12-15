/**
 * Leader for Trans (LFT) — Admin UI Scripts
 * Phase 4B: Theme Management, Responsive Drawer, Password Visibility, Charts
 */

(function () {
    'use strict';

    // Arabic-insensitive matching: أ/إ/آ → ا, ة → ه, ى → ي
    function normalizeSearchText(s) {
        return s.toLowerCase().replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').replace(/\s+/g, ' ').trim();
    }

    // 1. Theme Management (Light / Dark)
    // The inline <head> script already resolved saved choice → system preference,
    // so read the attribute instead of imposing a second default.
    function getCurrentTheme() {
        return localStorage.getItem('lft_theme')
            || document.documentElement.getAttribute('data-theme')
            || 'light';
    }

    function syncThemeControls(theme) {
        document.querySelectorAll('.lft-theme-toggle-btn').forEach(function (btn) {
            var isActive = btn.getAttribute('data-theme-val') === theme;
            btn.classList.toggle('active', isActive);
            btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
        });
    }

    function applyTheme(theme, persist) {
        document.documentElement.setAttribute('data-theme', theme);
        if (persist) {
            localStorage.setItem('lft_theme', theme);
        }
        syncThemeControls(theme);

        // Trigger custom event for charts and widgets
        window.dispatchEvent(new CustomEvent('lftThemeChanged', { detail: { theme: theme } }));
    }

    applyTheme(getCurrentTheme(), false);

    if (window.matchMedia) {
        var systemDark = window.matchMedia('(prefers-color-scheme: dark)');
        var onSystemChange = function (e) {
            if (!localStorage.getItem('lft_theme')) {
                applyTheme(e.matches ? 'dark' : 'light', false);
            }
        };
        if (systemDark.addEventListener) {
            systemDark.addEventListener('change', onSystemChange);
        }
    }

    // Keep tabs in sync when the theme is changed in another tab.
    window.addEventListener('storage', function (e) {
        if (e.key === 'lft_theme' && e.newValue) {
            applyTheme(e.newValue, false);
        }
    });

    document.addEventListener('DOMContentLoaded', function () {
        syncThemeControls(document.documentElement.getAttribute('data-theme'));

        // Attach theme button event listeners
        document.querySelectorAll('.lft-theme-toggle-btn').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                var newTheme = this.getAttribute('data-theme-val') || (document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark');
                applyTheme(newTheme, true);
            });
        });

        // Simple toggle button
        var simpleToggle = document.getElementById('lftThemeSimpleToggle');
        if (simpleToggle) {
            simpleToggle.addEventListener('click', function (e) {
                e.preventDefault();
                var nextTheme = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
                applyTheme(nextTheme, true);
            });
        }

        // Auth forms: block double submits and show a loading label.
        document.querySelectorAll('form[data-lft-auth-form]').forEach(function (form) {
            form.addEventListener('submit', function () {
                var submit = form.querySelector('[type="submit"]');
                if (!submit) return;
                var label = submit.querySelector('span');
                if (label && submit.getAttribute('data-loading-text')) {
                    label.textContent = submit.getAttribute('data-loading-text');
                }
                submit.disabled = true;
                submit.setAttribute('aria-busy', 'true');
            });
        });

        // 2. Mobile Sidebar Drawer — opening/closing is owned by Metronic's KTOffcanvas
        // (it toggles .aside-on and the overlay); a second toggle here would cancel it out.
        var asideMobileBtn = document.getElementById('kt_aside_mobile_toggle');
        var asideEl = document.getElementById('kt_aside') || document.querySelector('.aside');

        if (asideMobileBtn && asideEl && 'MutationObserver' in window) {
            var syncAsideExpanded = function () {
                asideMobileBtn.setAttribute('aria-expanded', asideEl.classList.contains('aside-on') ? 'true' : 'false');
            };
            new MutationObserver(syncAsideExpanded).observe(asideEl, { attributes: true, attributeFilter: ['class'] });
            syncAsideExpanded();
        }

        // 3. Password Visibility Toggle
        document.querySelectorAll('.lft-glass-toggle-pw').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                var targetId = this.getAttribute('data-target') || 'password';
                var input = document.getElementById(targetId);
                var icon = this.querySelector('i');
                if (input) {
                    var reveal = input.type === 'password';
                    input.type = reveal ? 'text' : 'password';
                    if (icon) {
                        icon.classList.toggle('fa-eye', !reveal);
                        icon.classList.toggle('fa-eye-slash', reveal);
                    }
                    this.setAttribute('aria-pressed', reveal ? 'true' : 'false');
                    this.setAttribute('aria-label', reveal ? 'إخفاء كلمة المرور' : 'إظهار كلمة المرور');
                }
            });
        });

        // 4. Table row dropdowns: tables scroll horizontally, so their menus are
        // positioned fixed to escape the scroll container instead of being clipped.
        // Capture phase runs before Bootstrap's delegated handler builds the instance.
        document.addEventListener('click', function (e) {
            var toggle = e.target.closest ? e.target.closest('[data-toggle="dropdown"]') : null;
            if (toggle && toggle.closest('table, .table-responsive') && !toggle.hasAttribute('data-popper-config')) {
                toggle.setAttribute('data-popper-config', '{"positionFixed":true}');
            }
        }, true);

        // 5. Icon-only row actions get an accessible name from their icon.
        var iconLabels = {
            'fa-edit': 'تعديل', 'fa-pen': 'تعديل', 'fa-pencil-alt': 'تعديل',
            'fa-trash': 'حذف', 'fa-trash-alt': 'حذف',
            'fa-eye': 'عرض', 'fa-ellipsis-v': 'خيارات', 'fa-ellipsis-h': 'خيارات',
            'fa-print': 'طباعة', 'fa-download': 'تحميل'
        };
        var labelIconButtons = function () {
            document.querySelectorAll('.btn-icon:not([aria-label])').forEach(function (btn) {
                if (btn.textContent.trim()) return;
                var icon = btn.querySelector('i');
                if (!icon) return;
                for (var cls in iconLabels) {
                    if (icon.classList.contains(cls)) {
                        btn.setAttribute('aria-label', iconLabels[cls]);
                        if (!btn.hasAttribute('title')) btn.setAttribute('title', iconLabels[cls]);
                        return;
                    }
                }
            });
        };
        labelIconButtons();
        if (window.jQuery) {
            window.jQuery(document).on('draw.dt', labelIconButtons);
        }

        // 6. Sidebar: highlight the current page and open its group.
        var asideMenu = document.getElementById('kt_aside_menu');
        if (asideMenu) {
            var trimPath = function (p) { return p.replace(/\/+$/, '') || '/'; };
            var herePath = trimPath(location.pathname);
            var links = asideMenu.querySelectorAll('a.menu-link[href]');
            var homePath = null;
            var bestLink = null;
            var bestScore = -1;
            links.forEach(function (a) {
                var url;
                if (a.getAttribute('href').indexOf('javascript') === 0) return;
                try { url = new URL(a.href); } catch (err) { return; }
                if (url.origin !== location.origin) return;
                var path = trimPath(url.pathname);
                if (homePath === null) homePath = path;
                var score = -1;
                if (path === herePath) {
                    score = path.length * 2 + (url.search === location.search ? 1 : 0);
                } else if (path !== homePath && herePath.indexOf(path + '/') === 0) {
                    score = path.length * 2;
                }
                if (score > bestScore) {
                    bestScore = score;
                    bestLink = a;
                }
            });
            if (bestLink) {
                var activeItem = bestLink.closest('.menu-item');
                activeItem.classList.add('menu-item-active');
                bestLink.setAttribute('aria-current', 'page');
                var group = activeItem.parentElement.closest('.menu-item');
                if (group) {
                    group.classList.add('menu-item-open', 'menu-item-here');
                }
            }
        }

        // 7. Sidebar page search (filters menu items by their visible labels).
        var sidebarSearch = document.getElementById('lftSidebarSearch');
        if (asideMenu && sidebarSearch) {
            var normalize = normalizeSearchText;
            var emptyNote = document.getElementById('lftSidebarEmpty');
            var topItems = asideMenu.querySelectorAll('.menu-nav > .menu-item');
            var filterMenu = function () {
                var q = normalize(sidebarSearch.value);
                var anyVisible = false;
                topItems.forEach(function (item) {
                    var label = item.querySelector('.menu-link > .menu-text');
                    var selfMatch = !!q && !!label && normalize(label.textContent).indexOf(q) !== -1;
                    var subs = item.querySelectorAll('.menu-subnav > .menu-item:not(.menu-item-parent)');
                    var subMatch = false;
                    subs.forEach(function (sub) {
                        var show = !q || selfMatch || normalize(sub.textContent).indexOf(q) !== -1;
                        sub.classList.toggle('lft-filter-hidden', !show);
                        if (show && q) subMatch = true;
                    });
                    var visible = !q || selfMatch || subMatch;
                    item.classList.toggle('lft-filter-hidden', !visible);
                    item.classList.toggle('lft-filter-open', !!q && subs.length > 0 && visible);
                    if (visible) anyVisible = true;
                });
                if (emptyNote) emptyNote.hidden = anyVisible;
            };
            sidebarSearch.addEventListener('input', filterMenu);
            sidebarSearch.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') {
                    sidebarSearch.value = '';
                    filterMenu();
                }
            });
        }

        // 8. Pages without a declared title borrow their first card title for the topbar
        var fallbackTitle = document.querySelector('#kt_header [data-lft-title-fallback]');
        if (fallbackTitle) {
            var cardTitle = document.querySelector('#kt_content .card-header .card-title, #kt_content .card-header .card-label');
            var titleText = cardTitle ? cardTitle.textContent.replace(/\s+/g, ' ').trim() : '';
            if (titleText && titleText.length <= 80) {
                fallbackTitle.textContent = titleText;
                var currentCrumb = document.querySelector('#kt_header .lft-page-topbar-current');
                if (currentCrumb) {
                    currentCrumb.textContent = titleText;
                }
                document.title = titleText + ' | Leader for Trans';
            }
        }

        // 9. Fullscreen Toggle
        var fullscreenBtn = document.getElementById('lftFullscreenToggle');
        if (fullscreenBtn) {
            fullscreenBtn.addEventListener('click', function (e) {
                e.preventDefault();
                if (!document.fullscreenElement) {
                    document.documentElement.requestFullscreen().catch(function () {});
                } else {
                    if (document.exitFullscreen) {
                        document.exitFullscreen().catch(function () {});
                    }
                }
            });
        }
    });

    // Shared confirm helpers (available even if bootstrap-select is missing)
    window.lftConfirmForm = function (form, opts) {
        opts = opts || {};
        if (!window.Swal) {
            if (window.confirm(opts.text || opts.title || 'متابعة؟')) form.submit();
            return false;
        }
        Swal.fire({
            title: opts.title || 'هل أنت متأكد؟',
            text: opts.text || '',
            icon: opts.icon || 'warning',
            showCancelButton: true,
            confirmButtonText: opts.confirmText || 'تأكيد',
            cancelButtonText: opts.cancelText || 'إلغاء',
            buttonsStyling: false,
            customClass: {
                confirmButton: 'btn btn-primary mx-1',
                cancelButton: 'btn btn-secondary mx-1',
            },
        }).then(function (result) {
            if (result.isConfirmed) form.submit();
        });
        return false;
    };

    window.lftAlert = function (message, icon) {
        if (!window.Swal) {
            window.alert(message);
            return;
        }
        Swal.fire({
            title: message,
            icon: icon || 'info',
            confirmButtonText: 'حسناً',
            buttonsStyling: false,
            customClass: { confirmButton: 'btn btn-primary mx-1' },
        });
    };

    // 10. Searchable dropdowns: every <select> becomes a bootstrap-select with live search.
    // Opt a select out with the data-native-select attribute.
    // Page scripts keep using the native select API; the observer below mirrors their
    // changes (new selects, cloned blocks, replaced options, .val(), disabled) into the widget.
    var $ = window.jQuery;
    if (!$ || !$.fn.selectpicker || !('MutationObserver' in window)) {
        return;
    }

    $.fn.selectpicker.defaults = $.extend({}, $.fn.selectpicker.defaults, {
        liveSearch: true,
        liveSearchPlaceholder: 'ابحث...',
        noneResultsText: 'لا توجد نتائج مطابقة لـ {0}',
        noneSelectedText: 'اختر'
    });

    // Never touch SweetAlert2's internal inputs (it keeps a hidden <select class="swal2-select">
    // in every popup; enhancing it surfaces a searchable dropdown inside delete confirms).
    var SKIP_SELECTOR = [
        '[data-native-select]',
        '.dataTables_length select',
        '.select2-hidden-accessible',
        '.swal2-select',
        '.swal2-container select',
        '.swal2-popup select'
    ].join(', ');
    var SKIP_CLOSEST = '.swal2-container, .swal2-popup, .swal2-actions';
    // Do not watch `selected`: live-search / highlight can flicker it and force refresh mid-typing.
    var OBSERVE_OPTIONS = { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled'] };
    var pendingRoots = [];
    var pendingRefresh = [];
    var flushQueued = false;
    var observer;

    var isEnhanced = function (sel) {
        return !!$.data(sel, 'selectpicker');
    };

    // bootstrap-select 1.14 uses <input type="search">. Chromium clears type=search
    // when the menu node is detached/re-parented during filtering — so char #1 vanishes
    // before char #2. Force type=text and patch refresh to restore the query.
    var hardenSearchBox = function (input) {
        if (!input || input.tagName !== 'INPUT') return;
        if (input.type === 'search') {
            try { input.type = 'text'; } catch (e) { input.setAttribute('type', 'text'); }
        }
        input.setAttribute('autocomplete', 'off');
    };

    var hardenSearchBoxes = function (root) {
        var scope = root && root.querySelectorAll ? root : document;
        scope.querySelectorAll('.bs-searchbox input').forEach(hardenSearchBox);
    };

    // refresh() rebuilds the widget and wipes the live-search input (only the next
    // keystroke survives). Never refresh while any search box is focused or a menu is open.
    var isLiveSearchFocused = function () {
        var active = document.activeElement;
        return !!(active && active.closest && active.closest('.bs-searchbox'));
    };

    var isSelectpickerBusy = function (sel) {
        if (isLiveSearchFocused()) return true;
        if (!sel || !sel.closest) return false;
        if (sel.getAttribute('data-lft-select-open') === '1') return true;
        var wrap = sel.closest('.bootstrap-select');
        if (!wrap) return false;
        if (wrap.classList.contains('show') || wrap.classList.contains('open')) return true;
        var btn = wrap.querySelector('.dropdown-toggle, [data-toggle="dropdown"]');
        if (btn && (btn.classList.contains('show') || btn.classList.contains('open'))) return true;
        var menu = wrap.querySelector('.dropdown-menu');
        if (menu && (menu.classList.contains('show') || menu.classList.contains('open'))) return true;
        var active = document.activeElement;
        return !!(active && active.closest && active.closest('.bootstrap-select') === wrap);
    };

    if ($.fn.selectpicker.Constructor && $.fn.selectpicker.Constructor.prototype) {
        var pickerProto = $.fn.selectpicker.Constructor.prototype;
        if (!pickerProto._lftRefreshPatched) {
            var originalRefresh = pickerProto.refresh;
            pickerProto.refresh = function () {
                var searchVal = '';
                var hadFocus = false;
                if (this.$searchbox && this.$searchbox.length) {
                    searchVal = this.$searchbox[0].value || '';
                    hadFocus = document.activeElement === this.$searchbox[0];
                }
                var result = originalRefresh.apply(this, arguments);
                hardenSearchBoxes(this.$newElement && this.$newElement[0]);
                hardenSearchBoxes(document.body);
                if (searchVal && this.$searchbox && this.$searchbox.length) {
                    if (this.$searchbox[0].value !== searchVal) {
                        this.$searchbox[0].value = searchVal;
                        try { this.$searchbox.trigger('input'); } catch (e) { /* ignore */ }
                    }
                    if (hadFocus) {
                        this.$searchbox.trigger('focus');
                        try {
                            var el = this.$searchbox[0];
                            var len = el.value.length;
                            el.setSelectionRange(len, len);
                        } catch (e2) { /* ignore */ }
                    }
                }
                return result;
            };
            pickerProto._lftRefreshPatched = true;
        }
    }

    var addSearchTokens = function (sel) {
        var added = false;
        Array.prototype.forEach.call(sel.options, function (opt) {
            if (opt.hasAttribute('data-tokens')) return;
            var tokens = normalizeSearchText(opt.textContent);
            if (tokens && tokens !== opt.textContent.toLowerCase().trim()) {
                opt.setAttribute('data-tokens', tokens);
                added = true;
            }
        });
        return added;
    };

    // A cloned block carries the widget markup but not its jQuery data; strip it so the
    // copy gets its own working widget.
    var unwrapClonedWidget = function (sel) {
        var wrap = sel.parentNode;
        wrap.parentNode.insertBefore(sel, wrap);
        wrap.parentNode.removeChild(wrap);
        $(sel).removeClass('bs-select-hidden').find('option.bs-title-option').remove();
    };

    var enhanceSelect = function (sel) {
        // Never touch SweetAlert2 internals (hidden select used for inputType:select)
        if (
            !sel
            || sel.classList.contains('swal2-select')
            || sel.classList.contains('swal2-input')
            || (sel.closest && sel.closest('.swal2-container, .swal2-popup, .swal2-actions'))
        ) {
            return;
        }
        // .selectpicker elements may already have been initialized by the plugin itself
        if (isEnhanced(sel)) {
            if (addSearchTokens(sel) && !isSelectpickerBusy(sel)) $(sel).selectpicker('refresh');
            return;
        }
        if ($(sel).is(SKIP_SELECTOR) || $(sel).closest(SKIP_CLOSEST).length || parseInt(sel.getAttribute('size'), 10) > 1) return;
        if (sel.parentNode && $(sel.parentNode).hasClass('bootstrap-select')) {
            unwrapClonedWidget(sel);
        }
        if (!sel.hasAttribute('data-container') && $(sel).closest('table, .table-responsive').length && !$(sel).closest('.modal').length) {
            sel.setAttribute('data-container', 'body');
        }
        addSearchTokens(sel);
        $(sel).selectpicker();
        hardenSearchBoxes(sel.parentNode);
        hardenSearchBoxes(document.body);
    };

    var isTitleOption = function (node) {
        return node.nodeType === 1 && node.classList.contains('bs-title-option');
    };

    var queueOnce = function (list, item) {
        if (list.indexOf(item) === -1) list.push(item);
    };

    var collectMutations = function (records) {
        records.forEach(function (record) {
            var target = record.target;
            var owner = target.nodeName === 'SELECT' ? target : (target.closest ? target.closest('select') : null);

            if (record.type === 'attributes') {
                if (owner) queueOnce(pendingRefresh, owner);
                return;
            }
            if (owner) {
                // Option list churn (AJAX refill of <option>s) used to queue refresh()
                // per node and freeze the tab — e.g. booking-service type → services.
                // Already-enhanced selects refresh explicitly from page scripts / $.val() / close.
                if (isEnhanced(owner)) return;
                var onlyTitleOption = Array.prototype.every.call(record.addedNodes, isTitleOption)
                    && Array.prototype.every.call(record.removedNodes, isTitleOption);
                if (!onlyTitleOption) queueOnce(pendingRoots, owner);
                return;
            }
            Array.prototype.forEach.call(record.addedNodes, function (node) {
                if (node.nodeType === 1 && (node.nodeName === 'SELECT' || node.querySelector('select'))) {
                    queueOnce(pendingRoots, node);
                }
            });
        });
    };

    var flush = function () {
        flushQueued = false;
        collectMutations(observer.takeRecords());
        observer.disconnect();

        var roots = pendingRoots.splice(0);
        var refresh = pendingRefresh.splice(0);

        roots.forEach(function (root) {
            if (!document.body.contains(root)) return;
            $(root).find('select').addBack('select').each(function () {
                enhanceSelect(this);
            });
        });
        // If the user is mid-search, keep the queue and wait for hidden.bs.select.
        if (isLiveSearchFocused()) {
            refresh.forEach(function (sel) { queueOnce(pendingRefresh, sel); });
            observer.takeRecords();
            observer.observe(document.body, OBSERVE_OPTIONS);
            return;
        }

        refresh.forEach(function (sel) {
            if (!isEnhanced(sel)) return;
            if (isSelectpickerBusy(sel)) {
                queueOnce(pendingRefresh, sel);
                return;
            }
            addSearchTokens(sel);
            $(sel).selectpicker('refresh');
        });

        observer.takeRecords();
        observer.observe(document.body, OBSERVE_OPTIONS);
    };

    $(document).on('shown.bs.select loaded.bs.select refreshed.bs.select', 'select', function () {
        this.setAttribute('data-lft-select-open', '1');
        hardenSearchBoxes($(this).closest('.bootstrap-select')[0]);
        hardenSearchBoxes(document.body);
    });

    // Capture the query before bootstrap-select's handler; restore if type=search
    // (or menu re-parent) wiped the input during createView/setMenuSize.
    document.addEventListener('input', function (e) {
        var input = e.target;
        if (!input || !input.closest || !input.closest('.bs-searchbox')) return;
        hardenSearchBox(input);
        var q = input.value;
        if (!q) return;
        requestAnimationFrame(function () {
            if (!input.isConnected) return;
            if (input.value === q) return;
            input.value = q;
            try { input.setSelectionRange(q.length, q.length); } catch (err) { /* ignore */ }
        });
    }, true);

    // 1.14-beta keydown treats the menu as closed (looks for BS3 .open) and re-triggers
    // the toggle click, which clears the search box before the next character lands.
    document.addEventListener('keydown', function (e) {
        var input = e.target;
        if (!input || !input.closest || !input.closest('.bs-searchbox')) return;
        var k = e.which || e.keyCode || 0;
        var printable = (k >= 48 && k <= 90) || (k >= 96 && k <= 105) || k === 32 || k === 229 || k === 0;
        if (printable) {
            e.stopImmediatePropagation();
        }
    }, true);

    // Never wipe the live-search query when the toggle is clicked while the menu is open
    // or while the search box is focused (plugin clears on every toggle click).
    document.addEventListener('click', function (e) {
        var btn = e.target && e.target.closest && e.target.closest('.bootstrap-select > .dropdown-toggle, .bootstrap-select > button');
        if (!btn) return;
        var wrap = btn.closest('.bootstrap-select');
        if (!wrap) return;
        var open = wrap.classList.contains('show') || wrap.classList.contains('open')
            || (wrap.querySelector('.dropdown-menu.show, .dropdown-menu.open'));
        var search = wrap.querySelector('.bs-searchbox input');
        if (!search) return;
        if (open || document.activeElement === search || (search.value && isLiveSearchFocused())) {
            var keep = search.value;
            requestAnimationFrame(function () {
                if (search.isConnected && keep && search.value !== keep) {
                    search.value = keep;
                    try { search.setSelectionRange(keep.length, keep.length); } catch (err) { /* ignore */ }
                }
            });
        }
    }, true);

    // Apply any deferred refreshes once the searchable dropdown closes.
    $(document).on('hidden.bs.select', 'select', function () {
        this.removeAttribute('data-lft-select-open');
        if (!isEnhanced(this)) return;
        queueOnce(pendingRefresh, this);
        queueFlush();
    });

    var queueFlush = function () {
        if (flushQueued) return;
        flushQueued = true;
        Promise.resolve().then(flush);
    };

    // bootstrap-select resets $.valHooks.select on first use, so value changes are caught at $.fn.val
    var nativeVal = $.fn.val;
    $.fn.val = function () {
        var result = nativeVal.apply(this, arguments);
        if (arguments.length) {
            this.each(function () {
                if (this.nodeName === 'SELECT' && isEnhanced(this) && !isSelectpickerBusy(this)) {
                    queueOnce(pendingRefresh, this);
                    queueFlush();
                }
            });
        }
        return result;
    };

    observer = new MutationObserver(function (records) {
        collectMutations(records);
        queueFlush();
    });

    // Runs after the page's own ready handlers, which often fill in options first.
    $(function () {
        queueOnce(pendingRoots, document.body);
        flush();
    });

    // Safety net: SweetAlert2 keeps a hidden <select class="swal2-select"> in every popup.
    // If bootstrap-select ever wraps it, destroy the widget and KEEP the native select hidden
    // (never .show() — that was surfacing an empty searchable dropdown in delete confirms).
    var destroySwalSelectpickers = function () {
        var $root = $('.swal2-container, .swal2-popup');
        if (!$root.length) return;

        $root.find('.bootstrap-select').each(function () {
            var $wrap = $(this);
            var $sel = $wrap.find('select').first();
            if ($sel.length && $.data($sel[0], 'selectpicker')) {
                try { $sel.selectpicker('destroy'); } catch (e) { /* ignore */ }
            } else if ($sel.length) {
                $wrap.before($sel);
                $wrap.remove();
            } else {
                $wrap.remove();
            }
        });

        $root.find('select.swal2-select, select.swal2-input, select').each(function () {
            var $sel = $(this);
            if ($.data(this, 'selectpicker')) {
                try { $sel.selectpicker('destroy'); } catch (e) { /* ignore */ }
            }
            // Swal's internal select must stay invisible
            this.style.setProperty('display', 'none', 'important');
            $sel.addClass('swal2-select').attr('aria-hidden', 'true');
        });
    };

    if (window.Swal && typeof Swal.fire === 'function') {
        var originalFire = Swal.fire.bind(Swal);
        Swal.fire = function () {
            var result = originalFire.apply(Swal, arguments);
            destroySwalSelectpickers();
            setTimeout(destroySwalSelectpickers, 0);
            setTimeout(destroySwalSelectpickers, 50);
            if (result && typeof result.then === 'function') {
                result.then(function () { destroySwalSelectpickers(); }, function () {});
            }
            return result;
        };
    }

    document.addEventListener('DOMContentLoaded', function () {
        if (!window.MutationObserver) return;
        var swalWatch = new MutationObserver(function () {
            if (document.querySelector('.swal2-container')) {
                destroySwalSelectpickers();
            }
        });
        swalWatch.observe(document.body, { childList: true, subtree: true });
    });
})();
