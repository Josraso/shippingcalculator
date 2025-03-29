/**
 * 2007-2025 PrestaShop
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License (AFL 3.0)
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * http://opensource.org/licenses/afl-3.0.php
 *
 * @author    Josraso <josraso@gmail.com>
 * @copyright 2025 PrestaShop SA
 * @license   Academic Free License (AFL 3.0)
 * @version   1.0.0
 */

document.addEventListener('DOMContentLoaded', function() {
    const calculator = {
        init: function() {
            this.countrySelect = document.getElementById('shipping-country');
            this.stateContainer = document.getElementById('shipping-state-container');
            this.stateSelect = document.getElementById('shipping-state');
            this.calculatorForm = document.getElementById('shipping-calculator-form');
            this.resultsContainer = document.getElementById('shipping-calculator-results');
            this.loadingIndicator = document.querySelector('.shipping-calculator-loading');
            this.errorContainer = document.querySelector('.shipping-calculator-error');

            if (this.countrySelect) {
                this.countrySelect.addEventListener('change', () => this.onCountryChange());
            }
            if (this.calculatorForm) {
                this.calculatorForm.addEventListener('submit', (e) => this.calculateShipping(e));
            }
        },

        onCountryChange: function() {
            const countryId = this.countrySelect.value;
            this.loadingIndicator.style.display = 'block';
            this.errorContainer.style.display = 'none';
            this.resultsContainer.innerHTML = '';

            fetch(this.calculatorForm.getAttribute('data-url'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    ajax: 1,
                    action: 'getStates',
                    id_country: countryId
                })
            })
            .then(response => response.json())
            .then(data => {
                this.loadingIndicator.style.display = 'none';
                if (data.success) {
                    this.updateStateSelect(data.data);
                } else {
                    throw new Error(data.error);
                }
            })
            .catch(error => {
                this.loadingIndicator.style.display = 'none';
                this.showError(error.message);
            });
        },

        updateStateSelect: function(data) {
            if (data.hasStates) {
                this.stateSelect.innerHTML = '<option value="">' + 
                    this.stateSelect.getAttribute('data-placeholder') + '</option>';
                
                data.states.forEach(state => {
                    const option = document.createElement('option');
                    option.value = state.id_state;
                    option.textContent = state.name;
                    this.stateSelect.appendChild(option);
                });

                this.stateContainer.style.display = 'block';
                this.stateSelect.required = data.requireState;
            } else {
                this.stateContainer.style.display = 'none';
                this.stateSelect.required = false;
                this.stateSelect.innerHTML = '';
            }
        },

        calculateShipping: function(event) {
            event.preventDefault();
            
            const formData = new FormData(this.calculatorForm);
            formData.append('ajax', 1);
            formData.append('action', 'calculateShipping');

            this.loadingIndicator.style.display = 'block';
            this.errorContainer.style.display = 'none';
            this.resultsContainer.innerHTML = '';

            fetch(this.calculatorForm.getAttribute('data-url'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams(formData)
            })
            .then(response => response.json())
            .then(data => {
                this.loadingIndicator.style.display = 'none';
                if (data.success) {
                    this.displayResults(data.data);
                } else {
                    throw new Error(data.error);
                }
            })
            .catch(error => {
                this.loadingIndicator.style.display = 'none';
                this.showError(error.message);
            });
        },

        displayResults: function(data) {
            let html = '<h4>' + this.resultsContainer.getAttribute('data-title') + '</h4>';
            html += '<p>' + this.resultsContainer.getAttribute('data-destination') + ': ' + 
                   data.country + (data.state ? ', ' + data.state : '') + '</p>';
            
            if (data.shipping_options.length > 0) {
                html += '<table><thead><tr>' +
                       '<th>' + this.resultsContainer.getAttribute('data-carrier') + '</th>' +
                       '<th>' + this.resultsContainer.getAttribute('data-delivery') + '</th>' +
                       '<th>' + this.resultsContainer.getAttribute('data-cost') + '</th>' +
                       '</tr></thead><tbody>';

                data.shipping_options.forEach(option => {
                    html += '<tr>' +
                           '<td>' + option.name + '</td>' +
                           '<td>' + option.delay + '</td>' +
                           '<td>' + option.price + '</td>' +
                           '</tr>';
                });

                html += '</tbody></table>';
            } else {
                html += '<p class="alert alert-warning">' + 
                        this.resultsContainer.getAttribute('data-no-carriers') + '</p>';
            }

            this.resultsContainer.innerHTML = html;
        },

        showError: function(message) {
            this.errorContainer.textContent = message;
            this.errorContainer.style.display = 'block';
        }
    };

    calculator.init();
});