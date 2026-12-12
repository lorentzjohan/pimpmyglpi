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

// Configuration page: drag and drop of the images, with an immediate preview and the same
// type / size checks as the server (which checks everything again on save).
// Loaded by GLPI through the plugin hook (with the CSP nonce), possibly before the page content.
(function () {
    'use strict';

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    function init() {
        var root = document.querySelector('[data-pimpmyglpi-config]');
        if (!root) {
            return;
        }

        var messages = {
            type: root.getAttribute('data-msg-type') || 'Unsupported file type. Accepted formats: %s.',
            size: root.getAttribute('data-msg-size') || 'The file is too large: %s at most.'
        };

        function hasFiles(event) {
            var types = event.dataTransfer && event.dataTransfer.types;
            return !!types && Array.prototype.indexOf.call(types, 'Files') !== -1;
        }

        function formatSize(bytes) {
            return bytes >= 1048576 ? (bytes / 1048576).toFixed(1).replace('.0', '') + ' MB' : Math.ceil(bytes / 1024) + ' KB';
        }

        // A file dropped next to a drop zone must not make the browser leave the page.
        ['dragover', 'drop'].forEach(function (type) {
            window.addEventListener(type, function (event) {
                if (hasFiles(event)) {
                    event.preventDefault();
                }
            });
        });

        // Confirmation before a destructive action (form attribute data-pimpmyglpi-confirm).
        root.querySelectorAll('form[data-pimpmyglpi-confirm]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                if (!window.confirm(form.getAttribute('data-pimpmyglpi-confirm'))) {
                    event.preventDefault();
                }
            });
        });

        // Ready-made CSS: replaces the content of the "CSS rules" field, without saving.
        var cssField = root.querySelector('textarea[name="custom_css"]');
        var presetStatus = root.querySelector('[data-pimpmyglpi-preset-status]');

        root.querySelectorAll('[data-pimpmyglpi-preset]').forEach(function (button) {
            button.addEventListener('click', function () {
                var template = document.getElementById('pimpmyglpi-preset-' + button.getAttribute('data-pimpmyglpi-preset'));
                if (!cssField || !template || !presetStatus) {
                    return;
                }

                cssField.value = template.content.textContent.trim();
                // Lets GLPI know that the form has unsaved changes.
                cssField.dispatchEvent(new Event('input', { bubbles: true }));
                cssField.dispatchEvent(new Event('change', { bubbles: true }));
                cssField.scrollTop = 0;

                presetStatus.textContent = (root.getAttribute('data-msg-preset-added') || '')
                    .replace('%s', button.getAttribute('data-pimpmyglpi-preset-label') || '');
                presetStatus.classList.remove('d-none');
            });
        });

        root.querySelectorAll('.pimpmyglpi-dropzone').forEach(function (zone) {
            var input = zone.querySelector('input[type="file"]');
            var preview = zone.querySelector('.pimpmyglpi-drop-preview');
            var selection = zone.querySelector('.pimpmyglpi-drop-selection');
            var name = zone.querySelector('.pimpmyglpi-drop-name');
            var clear = zone.querySelector('.pimpmyglpi-drop-clear');
            var error = zone.querySelector('.pimpmyglpi-drop-error');
            var originalPreview = Array.prototype.map.call(preview.childNodes, function (node) {
                return node.cloneNode(true);
            });
            var objectUrl = null;

            var formats = (zone.getAttribute('data-formats') || '').toLowerCase().split(',').map(function (format) {
                return format.trim();
            }).filter(Boolean);
            if (formats.indexOf('jpg') !== -1) {
                formats.push('jpeg');
            }
            var maxSize = Number.parseInt(zone.getAttribute('data-max-size'), 10) || 0;

            function reset() {
                if (objectUrl) {
                    URL.revokeObjectURL(objectUrl);
                    objectUrl = null;
                }
                preview.replaceChildren.apply(preview, originalPreview.map(function (node) {
                    return node.cloneNode(true);
                }));
                selection.classList.add('d-none');
                zone.classList.remove('has-file');
            }

            function showError(text) {
                error.textContent = text;
                error.classList.toggle('d-none', text === '');
            }

            function check(file) {
                var extension = (file.name.split('.').pop() || '').toLowerCase();
                if (formats.length && formats.indexOf(extension) === -1) {
                    return messages.type.replace('%s', zone.getAttribute('data-formats'));
                }
                if (maxSize && file.size > maxSize) {
                    return messages.size.replace('%s', formatSize(maxSize));
                }
                return '';
            }

            input.addEventListener('change', function () {
                var file = input.files && input.files[0];
                reset();
                showError('');
                if (!file) {
                    return;
                }
                var problem = check(file);
                if (problem !== '') {
                    input.value = '';
                    showError(problem);
                    return;
                }
                objectUrl = URL.createObjectURL(file);
                if (!objectUrl.startsWith('blob:')) {
                    return;
                }
                var image = document.createElement('img');
                image.alt = '';
                image.src = objectUrl;
                preview.replaceChildren(image);
                name.textContent = file.name + ' (' + formatSize(file.size) + ')';
                selection.classList.remove('d-none');
                zone.classList.add('has-file');
            });

            clear.addEventListener('click', function () {
                input.value = '';
                reset();
                showError('');
            });

            ['dragenter', 'dragover'].forEach(function (type) {
                zone.addEventListener(type, function (event) {
                    if (!hasFiles(event)) {
                        return;
                    }
                    event.preventDefault();
                    event.dataTransfer.dropEffect = 'copy';
                    zone.classList.add('is-dragover');
                });
            });

            zone.addEventListener('dragleave', function (event) {
                if (!zone.contains(event.relatedTarget)) {
                    zone.classList.remove('is-dragover');
                }
            });

            zone.addEventListener('drop', function (event) {
                event.preventDefault();
                zone.classList.remove('is-dragover');
                var files = event.dataTransfer && event.dataTransfer.files;
                if (!files || files.length === 0) {
                    return;
                }
                // Put the dropped file in the regular file input: the form is sent as usual.
                var transfer = new DataTransfer();
                transfer.items.add(files[0]);
                input.files = transfer.files;
                input.dispatchEvent(new Event('change', { bubbles: true }));
            });
        });
    }
})();
