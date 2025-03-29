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
 * @copyright 2007-2025 PrestaShop SA
 * @license   http://opensource.org/licenses/afl-3.0.php Academic Free License (AFL 3.0)
 * @version   1.0.0
 */

document.addEventListener('DOMContentLoaded', function() {
    initShippingCalculator();
});

function initShippingCalculator() {
    const countrySelect = document.getElementById('shipping_country');
    const calculateButton = document.querySelector('.calculate-shipping');
    
    if (countrySelect) {
        countrySelect.addEventListener('change', handleCountryChange);
    }
    
    if (calculateButton) {
        calculateButton.addEventListener('click', calculateShipping);
    }

    hideMessages();
}

function handleCountryChange() {
    const countryId = this.value;
    const statesContainer = document.getElementById('shipping_state_container');
    const stateSelect = document.getElementById('shipping_state');
    
    hideMessages();
    
    if (!countryId) {
        if (statesContainer) {
            statesContainer.style.display = 'none';
        }
        return;
    }

    const formData = new URLSearchParams();
    formData.append('action', 'getStates');
    formData.append('id_country', countryId);

    fetch(shippingCalculatorUrl, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded'
        },
        body: formData.toString()
    })
    .then(response => response.json())
    .then(response => {
        if (response.success && response.data) {
            if (response.data.hasStates) {
                updateStateSelect(response.data.states);
                statesContainer.style.display = 'block';
            } else {
                statesContainer.style.display = 'none';
                stateSelect.innerHTML = '';
            }
        } else {
            throw new Error(response.error || 'Error loading states');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        statesContainer.style.display = 'none';
        showError('Error al cargar las provincias');
    });
}

function calculateShipping() {
    const countryId = document.getElementById('shipping_country').value;
    const stateId = document.getElementById('shipping_state')?.value || '';
    const statesContainer = document.getElementById('shipping_state_container');
    
    hideMessages();
    
    if (!countryId) {
        showError('Por favor, seleccione un país');
        return;
    }

    // Si hay provincias visibles, verificar que se haya seleccionado una
    if (statesContainer && statesContainer.style.display !== 'none' && !stateId) {
        showError('Por favor, seleccione una provincia');
        return;
    }

    showLoadingMessage();

    const formData = new URLSearchParams();
    formData.append('action', 'calculateShipping');
    formData.append('id_product', currentProductId);
    formData.append('id_country', countryId);
    formData.append('id_state', stateId);

    fetch(shippingCalculatorUrl, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded'
        },
        body: formData.toString()
    })
    .then(response => response.json())
    .then(response => {
        hideLoadingMessage();
        
        if (response.success && response.data && response.data.shipping_options) {
            displayShippingCosts(response.data.shipping_options);
        } else {
            throw new Error(response.error || 'Error al calcular el envío');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        hideLoadingMessage();
        showError(error.message || 'Error al calcular el envío');
    });
}

function updateStateSelect(states) {
    const stateSelect = document.getElementById('shipping_state');
    if (!stateSelect) return;

    stateSelect.innerHTML = '<option value="">Seleccione una provincia</option>';
    
    states.forEach(state => {
        const option = document.createElement('option');
        option.value = state.id_state;
        option.textContent = state.name;
        stateSelect.appendChild(option);
    });
}

function displayShippingCosts(shippingOptions) {
    const resultsContainer = document.getElementById('shipping-calculator-results');
    const costsListContainer = resultsContainer.querySelector('.shipping-costs-list');
    
    if (!resultsContainer || !costsListContainer) return;

    let html = '<ul class="shipping-costs">';
    
    shippingOptions.forEach(carrier => {
        html += `
            <li class="shipping-cost-item">
                <div class="carrier-info">
                    <span class="carrier-name">${carrier.name}</span>
                    ${carrier.delay ? `<span class="carrier-delay">${carrier.delay}</span>` : ''}
                </div>
                <span class="carrier-price">${carrier.price}</span>
            </li>
        `;
    });
    
    html += '</ul>';
    
    costsListContainer.innerHTML = html;
    resultsContainer.style.display = 'block';
}

function showError(message) {
    const errorContainer = document.getElementById('shipping-calculator-error');
    if (errorContainer) {
        errorContainer.textContent = message;
        errorContainer.style.display = 'block';
    }
}

function showLoadingMessage() {
    const resultsContainer = document.getElementById('shipping-calculator-results');
    const costsListContainer = document.querySelector('.shipping-costs-list');
    
    if (resultsContainer) {
        resultsContainer.style.display = 'none';
    }
    
    if (costsListContainer) {
        costsListContainer.innerHTML = `
            <div class="calculating-message">
                <span>Calculando costes de envío...</span>
            </div>
        `;
    }
}

function hideLoadingMessage() {
    const calculatingMessage = document.querySelector('.calculating-message');
    if (calculatingMessage) {
        calculatingMessage.remove();
    }
}

function hideMessages() {
    const errorContainer = document.getElementById('shipping-calculator-error');
    const resultsContainer = document.getElementById('shipping-calculator-results');
    
    if (errorContainer) {
        errorContainer.style.display = 'none';
    }
    
    if (resultsContainer) {
        resultsContainer.style.display = 'none';
    }
}