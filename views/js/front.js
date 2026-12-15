/**
 * Calculadora de gastos de envío en la ficha de producto.
 *
 * Con delegación de eventos: PrestaShop vuelve a pintar el bloque al cambiar de combinación,
 * y el bloque también puede salir en la vista rápida de los listados.
 *
 * @author josra
 */
(function () {
    'use strict';

    // Última elección del cliente, para recuperarla cuando PrestaShop vuelve a pintar el bloque
    var last = { country: '', state: '', calculated: false };

    function esc(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function txt(box, key) {
        return box.getAttribute('data-txt-' + key) || '';
    }

    function el(box, cls) {
        return box.querySelector('.' + cls);
    }

    function post(box, params) {
        var body = [];
        params.ajax = 1;
        for (var k in params) {
            if (Object.prototype.hasOwnProperty.call(params, k)) {
                body.push(encodeURIComponent(k) + '=' + encodeURIComponent(params[k]));
            }
        }

        return fetch(box.getAttribute('data-url'), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: body.join('&')
        }).then(function (response) {
            return response.json().catch(function () {
                throw new Error(txt(box, 'error'));
            });
        }).then(function (json) {
            if (!json || !json.success) {
                throw new Error(json && json.error ? json.error : txt(box, 'error'));
            }

            return json.data;
        });
    }

    function busy(box, on) {
        el(box, 'js-sc-loading').style.display = on ? 'block' : 'none';
        var button = el(box, 'js-sc-submit');
        if (button) {
            button.disabled = !!on;
        }
    }

    function showError(box, message) {
        var error = el(box, 'js-sc-error');
        error.textContent = message || '';
        error.style.display = message ? 'block' : 'none';
    }

    /** Combinación y cantidad elegidas en la ficha (o en la vista rápida) */
    function productSelection(box) {
        var scope = box.closest('.modal') || document;
        var form = scope.querySelector('#add-to-cart-or-refresh') || scope.querySelector('form[action*="cart"]');
        var attr = box.getAttribute('data-id-product-attribute') || 0;
        var qty = 1;
        if (form) {
            var ipa = form.querySelector('[name="id_product_attribute"]');
            if (ipa && ipa.value) {
                attr = ipa.value;
            }
            var q = form.querySelector('[name="qty"]');
            if (q && parseInt(q.value, 10) > 0) {
                qty = parseInt(q.value, 10);
            }
        }

        return { attr: attr, qty: qty };
    }

    function loadStates(box, selected, then) {
        var country = el(box, 'js-sc-country').value;
        var wrap = el(box, 'js-sc-state-wrap');
        var select = el(box, 'js-sc-state');
        el(box, 'js-sc-results').innerHTML = '';
        showError(box, '');

        if (!country) {
            wrap.style.display = 'none';
            select.innerHTML = '';
            return;
        }

        busy(box, true);
        post(box, { action: 'getStates', id_country: country }).then(function (data) {
            busy(box, false);
            if (data.hasStates) {
                var html = '<option value="">' + esc(txt(box, 'state')) + '</option>';
                data.states.forEach(function (state) {
                    html += '<option value="' + esc(state.id_state) + '"' +
                        (String(state.id_state) === String(selected) ? ' selected' : '') + '>' +
                        esc(state.name) + '</option>';
                });
                select.innerHTML = html;
                wrap.style.display = 'block';
            } else {
                select.innerHTML = '';
                wrap.style.display = 'none';
            }
            if (then) {
                then();
            }
        }).catch(function (e) {
            busy(box, false);
            showError(box, e.message);
        });
    }

    function calculate(box) {
        var country = el(box, 'js-sc-country').value;
        var state = el(box, 'js-sc-state').value;
        var sel = productSelection(box);
        var results = el(box, 'js-sc-results');

        showError(box, '');
        results.innerHTML = '';
        busy(box, true);

        post(box, {
            action: 'calculateShipping',
            id_product: box.getAttribute('data-id-product'),
            id_product_attribute: sel.attr,
            qty: sel.qty,
            id_country: country,
            id_state: state
        }).then(function (data) {
            busy(box, false);
            last = { country: country, state: state, calculated: true };
            results.innerHTML = render(box, data, sel.qty);
        }).catch(function (e) {
            busy(box, false);
            showError(box, e.message);
        });
    }

    function render(box, data, qty) {
        var where = esc(data.country) + (data.state ? ', ' + esc(data.state) : '');
        var html = '<p class="shipping-calculator__destination">' + esc(txt(box, 'destination')) + ' <strong>' + where + '</strong>' +
            (qty > 1 ? ' (' + qty + ' ' + esc(txt(box, 'units')) + ')' : '') + '</p>';

        if (data.notice) {
            return html + '<p class="alert alert-info">' + esc(data.notice) + '</p>';
        }
        if (!data.shipping_options || !data.shipping_options.length) {
            return html + '<p class="alert alert-warning">' + esc(txt(box, 'none')) + '</p>';
        }

        html += '<table class="shipping-calculator__table"><thead><tr>' +
            '<th>' + esc(txt(box, 'carrier')) + '</th>' +
            '<th>' + esc(txt(box, 'delay')) + '</th>' +
            '<th>' + esc(txt(box, 'cost')) + '</th>' +
            '</tr></thead><tbody>';
        data.shipping_options.forEach(function (o) {
            html += '<tr>' +
                '<td data-label="' + esc(txt(box, 'carrier')) + '">' + esc(o.name) + '</td>' +
                '<td data-label="' + esc(txt(box, 'delay')) + '">' + esc(o.delay) + '</td>' +
                '<td data-label="' + esc(txt(box, 'cost')) + '" class="' + (o.free ? 'is-free' : '') + '">' + esc(o.price) + '</td>' +
                '</tr>';
        });
        html += '</tbody></table>';
        html += '<p class="shipping-calculator__note">' + esc(txt(box, 'note')) +
            (data.tax_label ? ' (' + esc(data.tax_label) + ')' : '') + '</p>';

        return html;
    }

    /** Prepara un bloque recién pintado: país marcado, sus provincias y, si ya se calculó, recalcula */
    function setup(box) {
        if (box.getAttribute('data-sc-ready')) {
            return;
        }
        box.setAttribute('data-sc-ready', '1');

        var countrySelect = el(box, 'js-sc-country');
        var stateWanted = box.getAttribute('data-default-state') || '';
        var recalc = false;
        if (last.country) {
            countrySelect.value = last.country;
            stateWanted = last.state;
            recalc = last.calculated;
        }
        if (countrySelect.value) {
            loadStates(box, stateWanted, recalc ? function () { calculate(box); } : null);
        }
    }

    function setupAll() {
        var boxes = document.querySelectorAll('.js-shipping-calculator');
        for (var i = 0; i < boxes.length; i++) {
            setup(boxes[i]);
        }
    }

    /** Cambio de cantidad en la ficha: si ya había un cálculo, se rehace */
    function onQtyChange(input) {
        if (!last.calculated) {
            return;
        }
        var scope = input.closest('.modal') || document;
        var shown = scope.querySelectorAll('.js-shipping-calculator');
        for (var i = 0; i < shown.length; i++) {
            if (el(shown[i], 'js-sc-results').innerHTML !== '') {
                calculate(shown[i]);
            }
        }
    }

    // El selector de cantidad del tema (TouchSpin) avisa con eventos de jQuery
    if (window.jQuery) {
        window.jQuery(document).on('change', 'input[name="qty"]', function () {
            onQtyChange(this);
        });
    }

    document.addEventListener('change', function (e) {
        if (!e.target || !e.target.classList) {
            return;
        }
        if (e.target.name === 'qty') {
            if (!window.jQuery) {
                onQtyChange(e.target);
            }
            return;
        }
        var box = e.target.closest('.js-shipping-calculator');
        if (!box) {
            return;
        }
        if (e.target.classList.contains('js-sc-country')) {
            last = { country: e.target.value, state: '', calculated: false };
            loadStates(box, '');
        } else if (e.target.classList.contains('js-sc-state')) {
            last.state = e.target.value;
            last.calculated = false;
            el(box, 'js-sc-results').innerHTML = '';
        }
    });

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form || !form.classList || !form.classList.contains('shipping-calculator__form')) {
            return;
        }
        e.preventDefault();
        calculate(form.closest('.js-shipping-calculator'));
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', setupAll);
    } else {
        setupAll();
    }

    // PrestaShop vuelve a pintar el bloque al cambiar de combinación y al abrir la vista rápida
    if (typeof MutationObserver !== 'undefined') {
        var pending = false;
        new MutationObserver(function () {
            if (pending) {
                return;
            }
            pending = true;
            setTimeout(function () {
                pending = false;
                setupAll();
            }, 150);
        }).observe(document.documentElement, { childList: true, subtree: true });
    }
})();
