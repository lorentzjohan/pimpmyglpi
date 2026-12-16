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
                changed(cssField);
                cssField.scrollTop = 0;

                presetStatus.textContent = (root.getAttribute('data-msg-preset-added') || '')
                    .replace('%s', button.getAttribute('data-pimpmyglpi-preset-label') || '');
                presetStatus.classList.remove('d-none');
            });
        });

        // Collapsible sections: expand or collapse all of them; a field the browser refuses
        // to submit opens its section, so that the error can be seen.
        var sections = root.querySelectorAll('details.pimpmyglpi-section, details.pimpmyglpi-section-card');
        root.querySelectorAll('[data-pimpmyglpi-sections]').forEach(function (button) {
            button.addEventListener('click', function () {
                var open = button.getAttribute('data-pimpmyglpi-sections') === 'open';
                sections.forEach(function (section) {
                    section.open = open;
                });
            });
        });
        root.addEventListener('invalid', function (event) {
            var section = event.target.closest ? event.target.closest('details') : null;
            if (section) {
                section.open = true;
            }
        }, true);

        // Color swatches (a style attribute in the template would need an inline style).
        root.querySelectorAll('[data-pimpmyglpi-swatch]').forEach(function (swatch) {
            var color = swatch.getAttribute('data-pimpmyglpi-swatch') || '';
            if (/^#[0-9a-f]{6}$/i.test(color)) {
                swatch.style.backgroundColor = color;
            }
        });

        function changed(field) {
            // Lets GLPI know that the form has unsaved changes.
            field.dispatchEvent(new Event('input', { bubbles: true }));
            field.dispatchEvent(new Event('change', { bubbles: true }));
        }

        function setColor(name, value) {
            var input = root.querySelector('input[type="color"][name="' + name + '"]');
            var toggle = root.querySelector('input[type="checkbox"][name="' + name + '_enabled"]');
            if (!input || !toggle) {
                return;
            }
            toggle.checked = value !== '';
            if (value !== '') {
                input.value = value;
                changed(input);
            }
            changed(toggle);
        }

        // Picking a color switches its field on.
        root.querySelectorAll('input[type="color"][data-pimpmyglpi-color]').forEach(function (input) {
            input.addEventListener('input', function () {
                var toggle = root.querySelector('input[type="checkbox"][name="' + input.getAttribute('data-pimpmyglpi-color') + '_enabled"]');
                if (toggle && !toggle.checked) {
                    toggle.checked = true;
                    changed(toggle);
                }
            });
        });

        // Ready-made colors: fill the color fields, without saving.
        var colorsStatus = root.querySelector('[data-pimpmyglpi-colors-status]');
        root.querySelectorAll('[data-pimpmyglpi-colors]').forEach(function (button) {
            button.addEventListener('click', function () {
                var colors = {};
                try {
                    colors = JSON.parse(button.getAttribute('data-pimpmyglpi-colors') || '{}');
                } catch (e) {
                    return;
                }
                Object.keys(colors).forEach(function (name) {
                    var value = String(colors[name] || '');
                    if (value === '' || /^#[0-9a-f]{6}$/i.test(value)) {
                        setColor(name, value);
                    }
                });
                if (colorsStatus) {
                    colorsStatus.textContent = (root.getAttribute('data-msg-colors-added') || '')
                        .replace('%s', button.getAttribute('data-pimpmyglpi-colors-label') || '');
                    colorsStatus.classList.remove('d-none');
                }
            });
        });

        // Sliders show their value.
        root.querySelectorAll('input.pimpmyglpi-range').forEach(function (range) {
            var output = range.parentElement.querySelector('.pimpmyglpi-range-value');
            var update = function () {
                if (output) {
                    output.textContent = range.value + ' ' + (range.getAttribute('data-pimpmyglpi-unit') || '');
                }
            };
            range.addEventListener('input', update);
            update();
        });

        // "Frosted glass look": translucent box with a blur.
        var glass = root.querySelector('[data-pimpmyglpi-glass]');
        if (glass) {
            glass.addEventListener('click', function () {
                [['login_box_opacity', '80'], ['login_box_blur', '14']].forEach(function (pair) {
                    var range = root.querySelector('input[name="' + pair[0] + '"]');
                    if (range) {
                        range.value = pair[1];
                        range.dispatchEvent(new Event('input', { bubbles: true }));
                        changed(range);
                    }
                });
            });
        }

        // Name of the chosen position of the login box.
        var positionName = root.querySelector('[data-pimpmyglpi-position-name]');
        root.querySelectorAll('input[name="login_position"]').forEach(function (radio) {
            radio.addEventListener('change', function () {
                if (!positionName || !radio.checked) {
                    return;
                }
                var label = radio.closest('label');
                var hidden = label ? label.querySelector('.visually-hidden, .form-check-label') : null;
                positionName.textContent = hidden ? hidden.textContent.trim() : '';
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
            // Number of the current selection: a preview read for a previous file is dropped.
            var selectionId = 0;

            var formats = (zone.getAttribute('data-formats') || '').toLowerCase().split(',').map(function (format) {
                return format.trim();
            }).filter(Boolean);
            if (formats.indexOf('jpg') !== -1) {
                formats.push('jpeg');
            }
            var maxSize = Number.parseInt(zone.getAttribute('data-max-size'), 10) || 0;

            function reset() {
                selectionId++;
                preview.replaceChildren.apply(preview, originalPreview.map(function (node) {
                    return node.cloneNode(true);
                }));
                selection.classList.add('d-none');
                zone.classList.remove('has-file');
            }

            // Preview of the chosen image, read as a data: URL (an <img> never runs a script, SVG included).
            function showPreview(file) {
                var id = selectionId;
                var reader = new FileReader();
                reader.addEventListener('load', function () {
                    if (id !== selectionId || typeof reader.result !== 'string' || !reader.result.startsWith('data:')) {
                        return;
                    }
                    var image = document.createElement('img');
                    image.alt = '';
                    image.src = reader.result;
                    preview.replaceChildren(image);
                });
                reader.readAsDataURL(file);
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
                if (zone.getAttribute('data-font') !== '1') {
                    showPreview(file);
                }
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
