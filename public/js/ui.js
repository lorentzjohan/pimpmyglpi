/**
 * -------------------------------------------------------------------------
 * PimpMyGLPI plugin for GLPI
 * -------------------------------------------------------------------------
 *
 * This file is part of PimpMyGLPI.
 *
 * PimpMyGLPI is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * PimpMyGLPI is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with PimpMyGLPI. If not, see <https://www.gnu.org/licenses/>.
 * -------------------------------------------------------------------------
 * @copyright Copyright (C) 2026 LORENTZ Johan
 * @license   GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 * @link      https://github.com/lorentzjohan
 * -------------------------------------------------------------------------
 */

// GLPI declares its own favicon after the plugins' header tags: keep only ours.

// Page script of PimpMyGLPI, loaded only when one of these features is used:
//  - texts of the login page (title, message, footer);
//  - footer of the pages and text of the helpdesk search bar;
//  - resizable list columns, saved for each user.
// Texts come from <meta name="pimpmyglpi:..."> tags written by GLPI (escaped), and are always
// inserted as text, never as HTML.
(function () {
    'use strict';

    function meta(name) {
        var tag = document.querySelector('meta[name="' + name + '"]');
        return tag ? (tag.getAttribute('content') || '').trim() : '';
    }

    function ready(callback) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', callback);
        } else {
            callback();
        }
    }

    // ---- Login page and the other access screens -----------------------------------------
    // GLPI maintenance page: the stylesheet comes inlined, it goes after the GLPI ones.
    function inlinedStylesheet() {
        var source = meta('pimpmyglpi:stylesheet');
        if (source.indexOf('data:text/css;base64,') !== 0 || document.querySelector('link[data-pimpmyglpi="stylesheet"]')) {
            return;
        }
        var link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = source;
        link.setAttribute('data-pimpmyglpi', 'stylesheet');
        document.head.appendChild(link);
    }

    function loginTexts() {
        var page = document.querySelector('.page-anonymous');
        if (!page) {
            return;
        }

        var title = meta('pimpmyglpi:login-title');
        var message = meta('pimpmyglpi:login-message');
        var footer = meta('pimpmyglpi:login-footer');
        var form = page.querySelector('.main-content-card form');
        var heading = form && form.querySelector('#login_name') ? form.querySelector('.card-header h2') : null;

        if (heading && title !== '') {
            heading.textContent = title;
        }

        if (heading && message !== '' && !page.querySelector('.pimpmyglpi-login-message')) {
            var paragraph = document.createElement('p');
            paragraph.className = 'pimpmyglpi-login-message';
            paragraph.textContent = message;
            heading.closest('.card-header').insertAdjacentElement('afterend', paragraph);
        }

        var footerBlock = page.querySelector('.container-tight > .text-center.text-muted');
        if (footerBlock && footer !== '' && !page.querySelector('.pimpmyglpi-login-footer')) {
            var line = document.createElement('div');
            line.className = 'pimpmyglpi-login-footer';
            line.textContent = footer;
            footerBlock.insertBefore(line, footerBlock.firstChild);
        }
    }

    // ---- Logged-in pages -----------------------------------------------------------------
    function pageFooter() {
        var text = meta('pimpmyglpi:footer');
        var body = document.body;
        if (text === '' || !body || body.classList.contains('iframed') || body.classList.contains('in_modal')
            || document.querySelector('.pimpmyglpi-footer')) {
            return;
        }

        var container = document.querySelector('.page-wrapper') || document.querySelector('.page');
        if (!container) {
            return;
        }

        var footer = document.createElement('footer');
        footer.className = 'pimpmyglpi-footer d-print-none';
        footer.textContent = text;
        container.appendChild(footer);
    }

    function helpdeskPlaceholder() {
        var text = meta('pimpmyglpi:helpdesk-placeholder');
        var input = document.querySelector('.helpdesk-home-container input.home-search');
        if (text !== '' && input) {
            input.setAttribute('placeholder', text);
        }
    }

    // ---- Resizable list columns ----------------------------------------------------------
    var MIN_WIDTH = 40;
    var MAX_AUTO_WIDTH = 600;
    var endpoint = '';
    var requests = {};
    var swallowClick = false;

    function csrfHeaders() {
        var headers = { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
        // GLPI 11 checks a token on AJAX requests; GLPI 12 relies on the browser headers.
        var token = document.querySelector('meta[property="glpi:csrf_token"]');
        if (token) {
            headers['X-Glpi-Csrf-Token'] = token.getAttribute('content') || '';
        }
        return headers;
    }

    function load(itemtype) {
        if (!requests[itemtype]) {
            requests[itemtype] = fetch(endpoint + '/' + encodeURIComponent(itemtype), {
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            }).then(function (response) {
                return response.ok ? response.json() : { enabled: false };
            }).catch(function () {
                return { enabled: false };
            });
        }
        return requests[itemtype];
    }

    function save(itemtype, data) {
        return fetch(endpoint + '/' + encodeURIComponent(itemtype), {
            method: 'POST',
            credentials: 'same-origin',
            headers: csrfHeaders(),
            body: JSON.stringify(data)
        }).catch(function () {
            // Not saved: the widths stay until the page is reloaded.
        });
    }

    function itemtypeOf(container) {
        var source = container.querySelector('[data-itemtype]');
        if (source && source.getAttribute('data-itemtype')) {
            return source.getAttribute('data-itemtype');
        }
        var input = container.querySelector('input[name="itemtype"]');
        return input ? input.value : '';
    }

    function columns(table) {
        return Array.prototype.filter.call(table.querySelectorAll('thead > tr > th[data-searchopt-id]'), function (th) {
            return th.offsetParent !== null;
        });
    }

    // Fixed layout: each column keeps the width it is given, content wraps inside.
    function freeze(table) {
        if (table.classList.contains('pimpmyglpi-fixed')) {
            return;
        }
        var headers = table.querySelectorAll('thead > tr > th');
        var widths = Array.prototype.map.call(headers, function (th) {
            return th.getBoundingClientRect().width;
        });
        Array.prototype.forEach.call(headers, function (th, index) {
            th.style.width = Math.round(widths[index]) + 'px';
        });
        table.classList.add('pimpmyglpi-fixed');
        updateTableWidth(table);
    }

    function updateTableWidth(table) {
        var total = 0;
        table.querySelectorAll('thead > tr > th').forEach(function (th) {
            total += Number.parseFloat(th.style.width) || th.getBoundingClientRect().width;
        });
        table.style.width = Math.max(Math.round(total), 0) + 'px';
        var wrapper = table.parentElement;
        if (wrapper) {
            wrapper.classList.toggle('pimpmyglpi-col-scroll', total > wrapper.clientWidth + 1);
        }
    }

    function unfreeze(table) {
        table.classList.remove('pimpmyglpi-fixed');
        table.style.width = '';
        if (table.parentElement) {
            table.parentElement.classList.remove('pimpmyglpi-col-scroll');
        }
        table.querySelectorAll('thead > tr > th').forEach(function (th) {
            if (th.hasAttribute('data-searchopt-id')) {
                th.style.width = '';
            }
        });
    }

    function applyWidths(table, widths) {
        var keys = Object.keys(widths || {});
        if (keys.length === 0) {
            return;
        }
        // Columns without a saved width keep their current width.
        freeze(table);
        columns(table).forEach(function (th) {
            var width = widths[th.getAttribute('data-searchopt-id')];
            if (width) {
                th.style.width = Math.max(MIN_WIDTH, width) + 'px';
            }
        });
        updateTableWidth(table);
    }

    function currentWidths(table) {
        var widths = {};
        columns(table).forEach(function (th) {
            widths[th.getAttribute('data-searchopt-id')] = Math.round(Number.parseFloat(th.style.width) || th.getBoundingClientRect().width);
        });
        return widths;
    }

    // Natural width of a column: its widest cell on one line.
    function fitWidth(table, th) {
        var index = th.cellIndex;
        var cells = [th];
        table.querySelectorAll('tbody > tr').forEach(function (row) {
            if (row.cells[index]) {
                cells.push(row.cells[index]);
            }
        });
        var previous = { layout: table.classList.contains('pimpmyglpi-fixed'), width: table.style.width, column: th.style.width };
        table.classList.remove('pimpmyglpi-fixed');
        table.classList.add('pimpmyglpi-measure');
        table.style.width = 'auto';
        th.style.width = 'auto';
        cells.forEach(function (cell) {
            cell.style.whiteSpace = 'nowrap';
        });
        var width = 0;
        cells.forEach(function (cell) {
            width = Math.max(width, cell.scrollWidth);
        });
        cells.forEach(function (cell) {
            cell.style.whiteSpace = '';
        });
        table.classList.remove('pimpmyglpi-measure');
        if (previous.layout) {
            table.classList.add('pimpmyglpi-fixed');
        }
        table.style.width = previous.width;
        th.style.width = previous.column;
        return Math.min(MAX_AUTO_WIDTH, Math.max(MIN_WIDTH, Math.ceil(width) + 2));
    }

    function addHandles(table, itemtype, labels) {
        columns(table).forEach(function (th) {
            if (th.querySelector('.pimpmyglpi-col-handle')) {
                return;
            }
            if (window.getComputedStyle(th).position === 'static') {
                th.classList.add('pimpmyglpi-col-static');
            }
            var handle = document.createElement('span');
            handle.className = 'pimpmyglpi-col-handle';
            handle.setAttribute('role', 'separator');
            handle.setAttribute('aria-orientation', 'vertical');
            handle.title = labels.handle || '';
            th.appendChild(handle);

            ['click', 'mousedown'].forEach(function (type) {
                handle.addEventListener(type, function (event) {
                    // Never sort the list when the border is used.
                    event.preventDefault();
                    event.stopPropagation();
                });
            });

            handle.addEventListener('pointerdown', function (event) {
                if (event.button !== 0) {
                    return;
                }
                event.preventDefault();
                event.stopPropagation();
                freeze(table);
                var startX = event.clientX;
                var startWidth = Number.parseFloat(th.style.width) || th.getBoundingClientRect().width;
                var moved = false;
                table.classList.add('pimpmyglpi-resizing');
                handle.setPointerCapture(event.pointerId);

                function move(moveEvent) {
                    var delta = moveEvent.clientX - startX;
                    if (document.dir === 'rtl' || document.documentElement.dir === 'rtl') {
                        delta = -delta;
                    }
                    if (Math.abs(delta) > 2) {
                        moved = true;
                    }
                    th.style.width = Math.max(MIN_WIDTH, Math.round(startWidth + delta)) + 'px';
                    updateTableWidth(table);
                }

                function stop() {
                    handle.removeEventListener('pointermove', move);
                    handle.removeEventListener('pointerup', stop);
                    handle.removeEventListener('pointercancel', stop);
                    table.classList.remove('pimpmyglpi-resizing');
                    if (moved) {
                        swallowClick = true;
                        window.setTimeout(function () {
                            swallowClick = false;
                        }, 300);
                        void save(itemtype, { widths: currentWidths(table) });
                    }
                }

                handle.addEventListener('pointermove', move);
                handle.addEventListener('pointerup', stop);
                handle.addEventListener('pointercancel', stop);
            });

            handle.addEventListener('dblclick', function (event) {
                event.preventDefault();
                event.stopPropagation();
                freeze(table);
                th.style.width = fitWidth(table, th) + 'px';
                updateTableWidth(table);
                void save(itemtype, { widths: currentWidths(table) });
            });
        });
    }

    function removeHandles(table) {
        table.querySelectorAll('.pimpmyglpi-col-handle').forEach(function (handle) {
            handle.parentNode.removeChild(handle);
        });
    }

    function button(icon, label, extraClass) {
        var element = document.createElement('button');
        element.type = 'button';
        element.className = 'btn btn-icon btn-sm px-1 me-1 me-xl-2 ' + extraClass;
        element.title = label;
        element.setAttribute('aria-label', label);
        var i = document.createElement('i');
        i.className = 'ti ' + icon;
        i.setAttribute('aria-hidden', 'true');
        element.appendChild(i);
        return element;
    }

    function setupTable(table) {
        var container = table.closest('[data-glpi-search-container]') || table.closest('.search-container') || table.closest('.card');
        if (!container) {
            return;
        }
        var itemtype = itemtypeOf(container);
        if (itemtype === '' || !/^[A-Za-z0-9_\\]{1,255}$/.test(itemtype)) {
            return;
        }

        load(itemtype).then(function (data) {
            if (!data || data.enabled !== true || !document.body.contains(table)) {
                return;
            }
            var labels = data.labels || {};
            var state = { mode: data.mode === true };
            applyWidths(table, data.widths);

            var controls = container.querySelector('.secondary-controls');
            if (!controls || controls.querySelector('.pimpmyglpi-col-toggle')) {
                if (state.mode) {
                    addHandles(table, itemtype, labels);
                }
                return;
            }

            var toggle = button('ti-arrows-horizontal', '', 'pimpmyglpi-col-toggle');
            var reset = button('ti-arrow-back-up', labels.reset || '', 'btn-ghost-secondary pimpmyglpi-col-reset');

            function render() {
                toggle.classList.toggle('btn-secondary', state.mode);
                toggle.classList.toggle('btn-ghost-secondary', !state.mode);
                toggle.setAttribute('aria-pressed', state.mode ? 'true' : 'false');
                toggle.title = state.mode ? (labels.toggle_on || '') : (labels.toggle_off || '');
                toggle.setAttribute('aria-label', toggle.title);
                reset.classList.toggle('d-none', !state.mode);
                if (state.mode) {
                    addHandles(table, itemtype, labels);
                } else {
                    removeHandles(table);
                }
            }

            toggle.addEventListener('click', function () {
                state.mode = !state.mode;
                render();
                void save(itemtype, { mode: state.mode });
                requests = {};
            });

            reset.addEventListener('click', function () {
                unfreeze(table);
                void save(itemtype, { widths: {} });
                delete requests[itemtype];
            });

            controls.insertBefore(reset, controls.firstChild);
            controls.insertBefore(toggle, controls.firstChild);
            render();
        });
    }

    function scanTables() {
        document.querySelectorAll('table.search-results').forEach(function (table) {
            if (table.getAttribute('data-pimpmyglpi-columns') === '1') {
                return;
            }
            table.setAttribute('data-pimpmyglpi-columns', '1');
            setupTable(table);
        });
    }

    function resizableColumns() {
        endpoint = meta('pimpmyglpi:columns');
        if (endpoint === '' || !window.fetch || !window.MutationObserver) {
            return;
        }

        // A click ending a drag must not sort the list.
        document.addEventListener('click', function (event) {
            if (swallowClick) {
                event.preventDefault();
                event.stopPropagation();
                swallowClick = false;
            }
        }, true);

        scanTables();
        // GLPI reloads the results (sort, pages, filters) without reloading the page.
        var timer = null;
        new MutationObserver(function () {
            window.clearTimeout(timer);
            timer = window.setTimeout(scanTables, 120);
        }).observe(document.body, { childList: true, subtree: true });
    }

    inlinedStylesheet();

    ready(function () {
        loginTexts();
        pageFooter();
        helpdeskPlaceholder();
        resizableColumns();
    });
})();
