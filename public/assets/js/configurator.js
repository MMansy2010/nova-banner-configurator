/**
 * NOVA Banner Configurator - Customer Frontend Controller
 *
 * Loads configuration dynamically from GET ./api/config.php,
 * handles live UI state, validates inputs & artwork selection,
 * and requests authoritative quotes from POST ./api/calculate.php.
 */

(() => {
    'use strict';

    const API_CONFIG_URL = './api/config.php';
    const API_CALCULATE_URL = './api/calculate.php';
    const API_ORDERS_URL = './api/orders.php';
    const DEBOUNCE_MS = 220;

    const MATERIAL_SWATCHES = {
        '13oz-frontlit-vinyl': './assets/images/mat-frontlit.jpg',
        '18oz-heavy-duty-vinyl': './assets/images/mat-heavy.jpg',
        '8oz-mesh-vinyl': './assets/images/mat-mesh.jpg',
        '15oz-matte-blockout': './assets/images/mat-blockout.jpg',
    };
    const DEFAULT_SWATCH = './assets/images/mat-heavy.jpg';

    function generateIdempotencyKey() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return window.crypto.randomUUID();
        }
        return 'ord-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12);
    }

    const state = {
        csrfToken: '',
        idempotencyKey: generateIdempotencyKey(),
        isSubmitting: false,
        settings: null,
        materials: [],
        finishingOptions: [],
        selectedMaterialId: null,
        selectedFinishingIds: new Set(),
        selectedFile: null,
        lastQuote: null,
        debounceTimer: null,
        activeRequestId: 0,
    };

    const el = {
        globalAlert: document.getElementById('globalAlert'),
        widthInput: document.getElementById('widthInput'),
        heightInput: document.getElementById('heightInput'),
        widthHint: document.getElementById('widthHint'),
        heightHint: document.getElementById('heightHint'),
        widthError: document.getElementById('widthError'),
        heightError: document.getElementById('heightError'),
        materialsContainer: document.getElementById('materialsContainer'),
        materialError: document.getElementById('materialError'),
        finishingContainer: document.getElementById('finishingContainer'),
        finishingError: document.getElementById('finishingError'),
        quantityInput: document.getElementById('quantityInput'),
        qtyDecrease: document.getElementById('qtyDecrease'),
        qtyIncrease: document.getElementById('qtyIncrease'),
        quantityHint: document.getElementById('quantityHint'),
        quantityError: document.getElementById('quantityError'),
        uploadDropzone: document.getElementById('uploadDropzone'),
        artworkInput: document.getElementById('artworkInput'),
        uploadHint: document.getElementById('uploadHint'),
        uploadError: document.getElementById('uploadError'),
        filePreviewCard: document.getElementById('filePreviewCard'),
        fileExtBadge: document.getElementById('fileExtBadge'),
        fileNameLabel: document.getElementById('fileNameLabel'),
        fileSizeLabel: document.getElementById('fileSizeLabel'),
        removeFileBtn: document.getElementById('removeFileBtn'),
        previewDimsBadge: document.getElementById('previewDimsBadge'),
        bannerMockup: document.getElementById('bannerMockup'),
        mockupSizeLabel: document.getElementById('mockupSizeLabel'),
        mockupMetricLabel: document.getElementById('mockupMetricLabel'),
        previewAreaSqm: document.getElementById('previewAreaSqm'),
        previewPerimeterM: document.getElementById('previewPerimeterM'),
        quoteStatusBadge: document.getElementById('quoteStatusBadge'),
        summaryErrorBox: document.getElementById('summaryErrorBox'),
        sumDimensions: document.getElementById('sumDimensions'),
        sumMetric: document.getElementById('sumMetric'),
        sumMaterial: document.getElementById('sumMaterial'),
        sumMaterialCost: document.getElementById('sumMaterialCost'),
        sumFinishingList: document.getElementById('sumFinishingList'),
        sumUnitPrice: document.getElementById('sumUnitPrice'),
        sumQuantity: document.getElementById('sumQuantity'),
        sumTotalPrice: document.getElementById('sumTotalPrice'),
        continueOrderBtn: document.getElementById('continueOrderBtn'),
        orderStageNotice: document.getElementById('orderStageNotice'),
        configuratorLayout: document.querySelector('.configurator-layout'),
        customerNameInput: document.getElementById('customerNameInput'),
        customerEmailInput: document.getElementById('customerEmailInput'),
        customerPhoneInput: document.getElementById('customerPhoneInput'),
        orderNotesInput: document.getElementById('orderNotesInput'),
        customerNameError: document.getElementById('customerNameError'),
        customerEmailError: document.getElementById('customerEmailError'),
        customerPhoneError: document.getElementById('customerPhoneError'),
        orderNotesError: document.getElementById('orderNotesError'),
        orderConfirmationCard: document.getElementById('orderConfirmationCard'),
        confOrderNumber: document.getElementById('confOrderNumber'),
        confCustomerName: document.getElementById('confCustomerName'),
        confDimensions: document.getElementById('confDimensions'),
        confMaterial: document.getElementById('confMaterial'),
        confFinishing: document.getElementById('confFinishing'),
        confQuantity: document.getElementById('confQuantity'),
        confArtwork: document.getElementById('confArtwork'),
        confTotalPrice: document.getElementById('confTotalPrice'),
        newOrderBtn: document.getElementById('newOrderBtn'),
    };

    function formatCurrency(amount) {
        const symbol = state.settings?.currency_symbol ?? '$';
        return `${symbol}${Number(amount).toFixed(2)}`;
    }

    function formatPricingType(type) {
        switch (type) {
            case 'flat':
                return 'Flat fee';
            case 'per_linear_m':
                return 'Per linear m';
            case 'per_sqm':
                return 'Per m\u00B2';
            default:
                return type;
        }
    }

    function setActiveProgressStep(stepName) {
        document.querySelectorAll('.progress-step').forEach((link) => {
            link.classList.toggle('is-active', link.dataset.step === stepName);
        });
    }

    function showGlobalError(message) {
        el.globalAlert.textContent = message;
        el.globalAlert.classList.remove('hidden');
    }

    function clearFieldErrors() {
        el.widthError.textContent = '';
        el.heightError.textContent = '';
        el.materialError.textContent = '';
        el.finishingError.textContent = '';
        el.quantityError.textContent = '';
        el.customerNameError.textContent = '';
        el.customerEmailError.textContent = '';
        el.customerPhoneError.textContent = '';
        el.orderNotesError.textContent = '';
        el.widthInput.classList.remove('is-invalid');
        el.heightInput.classList.remove('is-invalid');
        el.quantityInput.classList.remove('is-invalid');
        el.customerNameInput.classList.remove('is-invalid');
        el.customerEmailInput.classList.remove('is-invalid');
        el.customerPhoneInput.classList.remove('is-invalid');
        el.orderNotesInput.classList.remove('is-invalid');
        el.summaryErrorBox.classList.add('hidden');
        el.summaryErrorBox.textContent = '';
    }

    function applyFieldErrors(errors) {
        if (!errors) return;
        if (errors.width_inches) {
            el.widthError.textContent = errors.width_inches;
            el.widthInput.classList.add('is-invalid');
        }
        if (errors.height_inches) {
            el.heightError.textContent = errors.height_inches;
            el.heightInput.classList.add('is-invalid');
        }
        if (errors.material_id) {
            el.materialError.textContent = errors.material_id;
        }
        if (errors.finishing_ids) {
            el.finishingError.textContent = errors.finishing_ids;
        }
        if (errors.quantity) {
            el.quantityError.textContent = errors.quantity;
            el.quantityInput.classList.add('is-invalid');
        }
        if (errors.customer_name) {
            el.customerNameError.textContent = errors.customer_name;
            el.customerNameInput.classList.add('is-invalid');
        }
        if (errors.customer_email) {
            el.customerEmailError.textContent = errors.customer_email;
            el.customerEmailInput.classList.add('is-invalid');
        }
        if (errors.customer_phone) {
            el.customerPhoneError.textContent = errors.customer_phone;
            el.customerPhoneInput.classList.add('is-invalid');
        }
        if (errors.notes) {
            el.orderNotesError.textContent = errors.notes;
            el.orderNotesInput.classList.add('is-invalid');
        }
        if (errors.artwork) {
            el.uploadError.textContent = errors.artwork;
        }
    }

    function setQuoteStatus(status, label) {
        el.quoteStatusBadge.className = `quote-status ${status}`;
        el.quoteStatusBadge.textContent = label;
    }

    function updateVisualPreview() {
        const w = parseFloat(el.widthInput.value);
        const h = parseFloat(el.heightInput.value);
        if (!Number.isFinite(w) || !Number.isFinite(h) || w <= 0 || h <= 0) {
            return;
        }

        const maxBoxW = 240;
        const maxBoxH = 128;
        const ratio = w / h;

        let boxW = maxBoxW;
        let boxH = boxW / ratio;
        if (boxH > maxBoxH) {
            boxH = maxBoxH;
            boxW = boxH * ratio;
        }

        el.bannerMockup.style.width = `${Math.max(96, Math.round(boxW))}px`;
        el.bannerMockup.style.height = `${Math.max(44, Math.round(boxH))}px`;
        el.previewDimsBadge.textContent = `${w}" \u00D7 ${h}"`;
        el.mockupSizeLabel.textContent = `${w}" \u00D7 ${h}"`;
    }

    function renderMaterials() {
        el.materialsContainer.innerHTML = '';

        state.materials.forEach((mat, idx) => {
            const isSelected = state.selectedMaterialId === mat.id || (state.selectedMaterialId === null && idx === 0);
            if (isSelected) {
                state.selectedMaterialId = mat.id;
            }

            const label = document.createElement('label');
            label.className = `material-card${isSelected ? ' is-selected' : ''}`;

            const input = document.createElement('input');
            input.type = 'radio';
            input.name = 'material_id';
            input.value = String(mat.id);
            input.checked = isSelected;

            input.addEventListener('change', () => {
                state.selectedMaterialId = mat.id;
                document.querySelectorAll('#materialsContainer .material-card').forEach((c) => c.classList.remove('is-selected'));
                label.classList.add('is-selected');
                setActiveProgressStep('material');
                scheduleQuoteCalculation();
            });

            const swatchWrap = document.createElement('div');
            swatchWrap.className = 'material-swatch';
            const img = document.createElement('img');
            img.src = MATERIAL_SWATCHES[mat.slug] || DEFAULT_SWATCH;
            img.alt = `${mat.name} banner material swatch`;
            img.loading = 'lazy';
            img.addEventListener('error', () => {
                if (img.src !== DEFAULT_SWATCH) {
                    img.src = DEFAULT_SWATCH;
                }
            });
            swatchWrap.appendChild(img);

            const body = document.createElement('div');
            body.className = 'material-body';

            const top = document.createElement('div');
            top.className = 'option-top';
            const title = document.createElement('span');
            title.className = 'option-title';
            title.textContent = mat.name;
            const check = document.createElement('span');
            check.className = 'option-check';
            check.setAttribute('aria-hidden', 'true');
            check.innerHTML = '&#10003;';
            top.append(title, check);

            const desc = document.createElement('p');
            desc.className = 'option-desc';
            desc.textContent = mat.description || '';

            const priceRow = document.createElement('div');
            priceRow.className = 'option-price-row';
            const rateSpan = document.createElement('span');
            rateSpan.className = 'price-tag';
            rateSpan.textContent = `${formatCurrency(mat.price_per_sqm)} / m\u00B2`;

            const minSpan = document.createElement('span');
            minSpan.className = 'rate-type-tag';
            minSpan.textContent = mat.min_price > 0 ? `Min ${formatCurrency(mat.min_price)}` : 'No minimum';

            priceRow.append(rateSpan, minSpan);
            body.append(top, desc, priceRow);
            label.append(input, swatchWrap, body);
            el.materialsContainer.appendChild(label);
        });
    }

    function renderFinishingOptions() {
        el.finishingContainer.innerHTML = '';

        state.finishingOptions.forEach((opt) => {
            const isSelected = state.selectedFinishingIds.has(opt.id);

            const label = document.createElement('label');
            label.className = `finishing-card${isSelected ? ' is-selected' : ''}`;

            const input = document.createElement('input');
            input.type = 'checkbox';
            input.name = 'finishing_ids[]';
            input.value = String(opt.id);
            input.checked = isSelected;

            input.addEventListener('change', () => {
                if (input.checked) {
                    state.selectedFinishingIds.add(opt.id);
                    label.classList.add('is-selected');
                } else {
                    state.selectedFinishingIds.delete(opt.id);
                    label.classList.remove('is-selected');
                }
                setActiveProgressStep('finishing');
                scheduleQuoteCalculation();
            });

            const top = document.createElement('div');
            top.className = 'option-top';
            const title = document.createElement('span');
            title.className = 'option-title';
            title.textContent = opt.name;
            const check = document.createElement('span');
            check.className = 'option-check';
            check.setAttribute('aria-hidden', 'true');
            check.innerHTML = '&#10003;';
            top.append(title, check);

            const desc = document.createElement('p');
            desc.className = 'option-desc';
            desc.textContent = opt.description || '';

            const priceRow = document.createElement('div');
            priceRow.className = 'option-price-row';
            const rateSpan = document.createElement('span');
            rateSpan.className = 'price-tag';
            rateSpan.textContent = `+${formatCurrency(opt.price_value)}`;

            const typeSpan = document.createElement('span');
            typeSpan.className = 'rate-type-tag';
            typeSpan.textContent = formatPricingType(opt.pricing_type);

            priceRow.append(rateSpan, typeSpan);
            label.append(input, top, desc, priceRow);
            el.finishingContainer.appendChild(label);
        });
    }

    function applySettingsToInputs() {
        const s = state.settings;
        el.widthInput.min = String(s.min_width_inches);
        el.widthInput.max = String(s.max_width_inches);
        el.heightInput.min = String(s.min_height_inches);
        el.heightInput.max = String(s.max_height_inches);
        el.quantityInput.min = String(s.min_quantity);
        el.quantityInput.max = String(s.max_quantity);

        el.widthHint.textContent = `Range: ${s.min_width_inches}" \u2013 ${s.max_width_inches}"`;
        el.heightHint.textContent = `Range: ${s.min_height_inches}" \u2013 ${s.max_height_inches}"`;
        el.quantityHint.textContent = `Min ${s.min_quantity} \u2013 Max ${s.max_quantity}`;

        const exts = (s.allowed_upload_extensions || []).map((e) => e.toUpperCase()).join(', ');
        el.uploadHint.textContent = `Accepted formats: ${exts} \u2022 Maximum size: ${s.max_upload_mb} MB`;
        el.artworkInput.accept = (s.allowed_upload_extensions || []).map((e) => `.${e}`).join(',');

        const defaultW = Math.min(Math.max(72, s.min_width_inches), s.max_width_inches);
        const defaultH = Math.min(Math.max(36, s.min_height_inches), s.max_height_inches);
        el.widthInput.value = String(defaultW);
        el.heightInput.value = String(defaultH);
        el.quantityInput.value = String(Math.max(1, s.min_quantity));

        document.querySelectorAll('.preset-btn').forEach((btn) => {
            const pw = Number(btn.dataset.width);
            const ph = Number(btn.dataset.height);
            const inRange = pw >= s.min_width_inches && pw <= s.max_width_inches
                && ph >= s.min_height_inches && ph <= s.max_height_inches;
            btn.hidden = !inRange;
        });

        updateVisualPreview();
    }

    function renderQuote(quote) {
        state.lastQuote = quote;
        const { dimensions, material, finishing_options: finishings, pricing } = quote;

        el.mockupMetricLabel.textContent = `${dimensions.width_meters.toFixed(2)} m \u00D7 ${dimensions.height_meters.toFixed(2)} m`;
        el.previewAreaSqm.textContent = `${dimensions.area_sqm.toFixed(2)} m\u00B2`;
        el.previewPerimeterM.textContent = `${dimensions.perimeter_m.toFixed(2)} m`;

        el.sumDimensions.textContent = `${dimensions.width_inches}" \u00D7 ${dimensions.height_inches}"`;
        el.sumMetric.textContent = `${dimensions.area_sqm.toFixed(2)} m\u00B2 (${dimensions.width_meters.toFixed(2)} \u00D7 ${dimensions.height_meters.toFixed(2)} m)`;
        el.sumMaterial.textContent = material.name;
        el.sumMaterialCost.textContent = formatCurrency(pricing.unit_material_price);

        el.sumFinishingList.innerHTML = '';
        if (finishings.length === 0) {
            const none = document.createElement('div');
            none.className = 'finishing-summary-item';
            const labelSpan = document.createElement('span');
            labelSpan.textContent = 'No finishing selected';
            const feeSpan = document.createElement('span');
            feeSpan.textContent = formatCurrency(0);
            none.append(labelSpan, feeSpan);
            el.sumFinishingList.appendChild(none);
        } else {
            finishings.forEach((f) => {
                const row = document.createElement('div');
                row.className = 'finishing-summary-item';
                const nameSpan = document.createElement('span');
                nameSpan.textContent = f.name;
                const feeSpan = document.createElement('span');
                feeSpan.textContent = formatCurrency(f.unit_calculated_fee);
                row.append(nameSpan, feeSpan);
                el.sumFinishingList.appendChild(row);
            });
        }

        el.sumUnitPrice.textContent = formatCurrency(pricing.unit_price);
        el.sumQuantity.textContent = String(pricing.quantity);
        el.sumTotalPrice.textContent = formatCurrency(pricing.total_price);

        setQuoteStatus('is-ready', 'Verified');
    }

    function clearQuotePrices() {
        state.lastQuote = null;
        el.sumMaterialCost.textContent = '--';
        el.sumFinishingList.innerHTML = '';
        el.sumUnitPrice.textContent = '--';
        el.sumTotalPrice.textContent = '--';
    }

    async function requestQuote() {
        if (!state.settings || state.selectedMaterialId === null) return;

        clearFieldErrors();
        setQuoteStatus('is-loading', 'Updating...');
        el.orderStageNotice.classList.add('hidden');

        const requestId = ++state.activeRequestId;
        const payload = {
            width_inches: el.widthInput.value === '' ? null : Number(el.widthInput.value),
            height_inches: el.heightInput.value === '' ? null : Number(el.heightInput.value),
            quantity: el.quantityInput.value === '' ? null : Number(el.quantityInput.value),
            material_id: state.selectedMaterialId,
            finishing_ids: Array.from(state.selectedFinishingIds),
        };

        try {
            const response = await fetch(API_CALCULATE_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload),
            });

            if (requestId !== state.activeRequestId) {
                return;
            }

            const result = await response.json();

            if (!response.ok || !result.success) {
                setQuoteStatus('is-error', 'Check inputs');
                clearQuotePrices();
                if (response.status === 422 && result.errors) {
                    applyFieldErrors(result.errors);
                } else {
                    el.summaryErrorBox.textContent = result.message || 'Unable to calculate quote.';
                    el.summaryErrorBox.classList.remove('hidden');
                }
                return;
            }

            renderQuote(result.data);
        } catch (err) {
            if (requestId !== state.activeRequestId) return;
            setQuoteStatus('is-error', 'Offline');
            clearQuotePrices();
            el.summaryErrorBox.textContent = 'Network error while contacting pricing server.';
            el.summaryErrorBox.classList.remove('hidden');
        }
    }

    function scheduleQuoteCalculation() {
        updateVisualPreview();
        window.clearTimeout(state.debounceTimer);
        state.debounceTimer = window.setTimeout(requestQuote, DEBOUNCE_MS);
    }

    function validateSelectedFile(file) {
        el.uploadError.textContent = '';
        if (!file || !state.settings) return;

        const allowedExts = state.settings.allowed_upload_extensions || ['pdf', 'png', 'jpg', 'jpeg'];
        const maxBytes = (state.settings.max_upload_mb || 25) * 1024 * 1024;
        const ext = (file.name.split('.').pop() || '').toLowerCase();

        if (!allowedExts.includes(ext)) {
            el.uploadError.textContent = `Unsupported file format ".${ext}". Allowed: ${allowedExts.join(', ').toUpperCase()}.`;
            el.artworkInput.value = '';
            return;
        }

        if (file.size > maxBytes) {
            el.uploadError.textContent = `File exceeds the maximum allowed size of ${state.settings.max_upload_mb} MB.`;
            el.artworkInput.value = '';
            return;
        }

        state.selectedFile = file;
        el.fileExtBadge.textContent = ext.toUpperCase();
        el.fileNameLabel.textContent = file.name;
        el.fileSizeLabel.textContent = `${(file.size / (1024 * 1024)).toFixed(2)} MB`;
        el.filePreviewCard.classList.remove('hidden');
        setActiveProgressStep('artwork');
    }

    function clearSelectedFile() {
        state.selectedFile = null;
        el.artworkInput.value = '';
        el.uploadError.textContent = '';
        el.filePreviewCard.classList.add('hidden');
    }

    function bindEvents() {
        el.widthInput.addEventListener('input', () => {
            setActiveProgressStep('dimensions');
            scheduleQuoteCalculation();
        });
        el.heightInput.addEventListener('input', () => {
            setActiveProgressStep('dimensions');
            scheduleQuoteCalculation();
        });
        el.quantityInput.addEventListener('input', scheduleQuoteCalculation);

        document.querySelectorAll('.progress-step').forEach((link) => {
            link.addEventListener('click', () => {
                setActiveProgressStep(link.dataset.step);
            });
        });

        document.querySelectorAll('.preset-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                el.widthInput.value = btn.dataset.width;
                el.heightInput.value = btn.dataset.height;
                setActiveProgressStep('dimensions');
                scheduleQuoteCalculation();
            });
        });

        el.qtyDecrease.addEventListener('click', () => {
            const min = state.settings?.min_quantity ?? 1;
            const current = parseInt(el.quantityInput.value, 10) || min;
            if (current > min) {
                el.quantityInput.value = String(current - 1);
                scheduleQuoteCalculation();
            }
        });

        el.qtyIncrease.addEventListener('click', () => {
            const max = state.settings?.max_quantity ?? 500;
            const current = parseInt(el.quantityInput.value, 10) || 1;
            if (current < max) {
                el.quantityInput.value = String(current + 1);
                scheduleQuoteCalculation();
            }
        });

        el.uploadDropzone.addEventListener('click', () => el.artworkInput.click());
        el.uploadDropzone.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                el.artworkInput.click();
            }
        });

        el.uploadDropzone.addEventListener('dragover', (e) => {
            e.preventDefault();
            el.uploadDropzone.classList.add('is-dragover');
        });

        el.uploadDropzone.addEventListener('dragleave', () => {
            el.uploadDropzone.classList.remove('is-dragover');
        });

        el.uploadDropzone.addEventListener('drop', (e) => {
            e.preventDefault();
            el.uploadDropzone.classList.remove('is-dragover');
            const file = e.dataTransfer?.files?.[0];
            if (file) validateSelectedFile(file);
        });

        el.artworkInput.addEventListener('change', () => {
            const file = el.artworkInput.files?.[0];
            if (file) validateSelectedFile(file);
        });

        el.removeFileBtn.addEventListener('click', clearSelectedFile);
        el.continueOrderBtn.addEventListener('click', submitOrder);
        el.newOrderBtn.addEventListener('click', resetForNewOrder);
    }

    function renderConfirmation(order) {
        const dims = order.dimensions;
        const pricing = order.pricing;
        const finishingNames = (order.finishing_options || []).map((f) => f.name);

        el.confOrderNumber.textContent = order.order_number;
        el.confCustomerName.textContent = order.customer_name;
        el.confDimensions.textContent = `${dims.width_inches}" \u00D7 ${dims.height_inches}" (${dims.area_sqm.toFixed(2)} m\u00B2)`;
        el.confMaterial.textContent = order.material.name;
        el.confFinishing.textContent = finishingNames.length > 0 ? finishingNames.join(', ') : 'None';
        el.confQuantity.textContent = String(pricing.quantity);
        el.confArtwork.textContent = order.artwork
            ? `${order.artwork.original_name} (${(order.artwork.file_size / (1024 * 1024)).toFixed(2)} MB)`
            : 'No artwork attached';
        el.confTotalPrice.textContent = formatCurrency(pricing.total_price);

        el.configuratorLayout.classList.add('hidden');
        el.orderConfirmationCard.classList.remove('hidden');
        el.orderConfirmationCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    async function submitOrder() {
        if (state.isSubmitting || !state.settings || state.selectedMaterialId === null) {
            return;
        }

        clearFieldErrors();
        el.uploadError.textContent = '';
        el.orderStageNotice.classList.add('hidden');

        state.isSubmitting = true;
        el.continueOrderBtn.disabled = true;
        el.continueOrderBtn.textContent = 'Submitting Order...';

        const formData = new FormData();
        formData.append('csrf_token', state.csrfToken);
        formData.append('idempotency_key', state.idempotencyKey);
        formData.append('width_inches', el.widthInput.value);
        formData.append('height_inches', el.heightInput.value);
        formData.append('quantity', el.quantityInput.value);
        formData.append('material_id', String(state.selectedMaterialId));
        formData.append('finishing_ids', JSON.stringify(Array.from(state.selectedFinishingIds)));
        formData.append('customer_name', el.customerNameInput.value.trim());
        formData.append('customer_email', el.customerEmailInput.value.trim());
        formData.append('customer_phone', el.customerPhoneInput.value.trim());
        formData.append('notes', el.orderNotesInput.value.trim());

        if (state.selectedFile) {
            formData.append('artwork', state.selectedFile);
        }

        try {
            const response = await fetch(API_ORDERS_URL, {
                method: 'POST',
                headers: {
                    'X-CSRF-Token': state.csrfToken,
                    'X-Idempotency-Key': state.idempotencyKey,
                },
                body: formData,
            });

            const result = await response.json();

            if (!response.ok || !result.success) {
                if (response.status === 422 && result.errors) {
                    applyFieldErrors(result.errors);
                    const firstInvalid = document.querySelector('.is-invalid');
                    if (firstInvalid) {
                        firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        firstInvalid.focus();
                    }
                }
                el.summaryErrorBox.textContent = result.message || 'Please fix the highlighted errors and try again.';
                el.summaryErrorBox.classList.remove('hidden');
                return;
            }

            renderConfirmation(result.data);
        } catch (err) {
            el.summaryErrorBox.textContent = 'Network error while submitting order. Please try again.';
            el.summaryErrorBox.classList.remove('hidden');
        } finally {
            state.isSubmitting = false;
            el.continueOrderBtn.disabled = false;
            el.continueOrderBtn.textContent = 'Submit Order';
        }
    }

    function resetForNewOrder() {
        state.idempotencyKey = generateIdempotencyKey();
        clearSelectedFile();
        clearFieldErrors();
        el.customerNameInput.value = '';
        el.customerEmailInput.value = '';
        el.customerPhoneInput.value = '';
        el.orderNotesInput.value = '';
        el.orderConfirmationCard.classList.add('hidden');
        el.configuratorLayout.classList.remove('hidden');
        setActiveProgressStep('dimensions');
        requestQuote();
    }

    function initScrollSpy() {
        if (!('IntersectionObserver' in window)) return;

        const sectionStepMap = [
            { id: 'step-dimensions', step: 'dimensions' },
            { id: 'step-material', step: 'material' },
            { id: 'step-finishing', step: 'finishing' },
            { id: 'step-artwork', step: 'artwork' },
            { id: 'step-details', step: 'details' },
        ];

        const observer = new IntersectionObserver(
            (entries) => {
                const visible = entries
                    .filter((entry) => entry.isIntersecting)
                    .sort((a, b) => b.intersectionRatio - a.intersectionRatio);
                if (visible.length > 0) {
                    const match = sectionStepMap.find((s) => s.id === visible[0].target.id);
                    if (match) {
                        setActiveProgressStep(match.step);
                    }
                }
            },
            { rootMargin: '-22% 0px -55% 0px', threshold: [0.1, 0.35] }
        );

        sectionStepMap.forEach(({ id }) => {
            const node = document.getElementById(id);
            if (node) observer.observe(node);
        });
    }

    async function init() {
        bindEvents();
        initScrollSpy();

        try {
            const response = await fetch(API_CONFIG_URL, { method: 'GET' });
            const result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(result.message || 'Failed to load configurator configuration.');
            }

            state.csrfToken = result.data.csrf_token || '';
            state.settings = result.data.settings;
            state.materials = result.data.materials || [];
            state.finishingOptions = result.data.finishing_options || [];

            applySettingsToInputs();
            renderMaterials();
            renderFinishingOptions();
            await requestQuote();
        } catch (err) {
            setQuoteStatus('is-error', 'Unavailable');
            showGlobalError(err.message || 'Unable to load banner configurator. Please refresh the page.');
        }
    }

    document.addEventListener('DOMContentLoaded', init);
})();
