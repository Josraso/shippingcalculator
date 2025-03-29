/**
 * 2007-2025 PrestaShop
 *
 * @author    Josraso <josraso@gmail.com>
 * @copyright 2007-2025 PrestaShop SA
 * @license   http://opensource.org/licenses/afl-3.0.php Academic Free License (AFL 3.0)
 * @version   v4
 * @date      2025-03-02 22:25:22
 */

document.addEventListener('DOMContentLoaded', function() {
    var calculator = document.getElementById('shipping-calculator-form');
    if (!calculator) return;

    var countrySelect = document.getElementById('shipping_country');
    var stateSelect = document.getElementById('shipping_state');
    var stateWrapper = document.getElementById('state-wrapper');
    var calculateButton = document.getElementById('calculate-shipping');
    var resultsDiv = document.getElementById('shipping-results');

    // Manejar cambios en el país seleccionado
    countrySelect.addEventListener('change', function() {
        var countryId = this.value;
        if (!countryId) {
            stateWrapper.style.display = 'none';
            stateSelect.innerHTML = '';
            calculateButton.disabled = true;
            return;
        }

        // Obtener estados/provincias
        fetch(calculator.getAttribute('data-ajax-url'), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: 'action=getStates&id_country=' + countryId
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                if (data.data.hasStates && data.data.requireState) {
                    // Llenar el select de estados
                    var options = '<option value="">Select state/province</option>';
                    data.data.states.forEach(function(state) {
                        options += `<option value="${state.id_state}">${state.name}</option>`;
                    });
                    stateSelect.innerHTML = options;
                    stateWrapper.style.display = 'block';
                    calculateButton.disabled = true;
                } else {
                    stateWrapper.style.display = 'none';
                    stateSelect.innerHTML = '';
                    calculateButton.disabled = false;
                }
            } else {
                stateWrapper.style.display = 'none';
                console.error('Error loading states:', data.error);
                calculateButton.disabled = false;
            }
        })
        .catch(error => {
            console.error('Error:', error);
            stateWrapper.style.display = 'none';
            calculateButton.disabled = false;
        });
    });

    // Habilitar botón cuando se selecciona un estado
    stateSelect.addEventListener('change', function() {
        calculateButton.disabled = !this.value;
    });

    // Manejar el envío del formulario
    calculator.addEventListener('submit', function(e) {
        e.preventDefault();
        
        resultsDiv.innerHTML = '<div class="loading"></div>';
        document.querySelector('.loading').style.display = 'block';

        var formData = new FormData(this);
        formData.append('action', 'calculateShipping');

        fetch(this.getAttribute('data-ajax-url'), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: new URLSearchParams(formData)
        })
        .then(response => response.json())
        .then(data => {
            document.querySelector('.loading').style.display = 'none';
            
            if (data.success) {
                var result = '<h3>Shipping Options</h3>';
                if (data.data.shipping_options.length > 0) {
                    data.data.shipping_options.forEach(function(option) {
                        result += `
                            <div class="shipping-option">
                                <div class="carrier-info">
                                    <div class="carrier-name">${option.name}</div>
                                    <div class="carrier-delay">${option.delay}</div>
                                </div>
                                <div class="price ${option.price === 'Free' ? 'free' : ''}">${option.price}</div>
                            </div>`;
                    });
                } else {
                    result += '<div class="error-message">No shipping options available</div>';
                }
                resultsDiv.innerHTML = result;
            } else {
                resultsDiv.innerHTML = `<div class="error-message">${data.error}</div>`;
            }
        })
        .catch(error => {
            document.querySelector('.loading').style.display = 'none';
            resultsDiv.innerHTML = '<div class="error-message">An error occurred. Please try again.</div>';
            console.error('Error:', error);
        });
    });
});