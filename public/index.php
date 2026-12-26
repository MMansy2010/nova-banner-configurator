<?php
/**
 * NOVA Banner Configurator - Customer Configurator Page
 *
 * Stage 3 Visual Redesign: Editorial B2B commercial print experience
 * powered by Stage 2 APIs (GET ./api/config.php and POST ./api/calculate.php).
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars(APP_NAME, ENT_QUOTES, 'UTF-8') ?> — Custom Large-Format Banners</title>
    <script>(function(){try{if(localStorage.getItem('nova_storefront_theme')==='dark'){document.documentElement.setAttribute('data-theme','dark');}}catch(e){}})();</script>
    <link rel="stylesheet" href="./assets/css/style.css">
    <script src="./assets/js/storefront-theme.js" defer></script>
</head>
<body>
    <!-- Top Navigation -->
    <header class="site-header">
        <div class="container header-inner">
            <a href="#top" class="brand" aria-label="NOVA Large-Format Print Studio">
                <span class="brand-mark" aria-hidden="true">N</span>
                <span class="brand-text">
                    <span class="brand-name">NOVA</span>
                    <span class="brand-sub">Large-Format Print Studio</span>
                </span>
            </a>

            <nav class="header-nav" aria-label="Primary navigation">
                <a href="#step-dimensions">Dimensions</a>
                <a href="#step-material">Materials</a>
                <a href="#step-finishing">Finishing</a>
                <a href="#step-artwork">Artwork</a>
            </nav>

            <div class="header-actions">
                <button type="button" class="theme-toggle-btn" data-theme-toggle aria-label="Switch to Dark Mode"></button>
                <a href="#configurator" class="header-cta">Configure Banner</a>
            </div>
        </div>
    </header>

    <main id="top">
        <!-- Editorial Hero Section -->
        <section class="hero-section">
            <div class="container hero-grid">
                <div class="hero-copy">
                    <p class="hero-kicker">Commercial Large-Format Printing</p>
                    <h1>Precision-Printed Banners. Made to Stand Out.</h1>
                    <p class="hero-lead">
                        Specify custom inch dimensions, choose commercial-grade vinyl or wind-through mesh,
                        and configure production finishing with real-time server-verified pricing.
                    </p>

                    <div class="hero-actions">
                        <a href="#configurator" class="btn-primary">Configure Your Banner</a>
                        <a href="#step-material" class="btn-secondary">Explore Materials</a>
                    </div>

                    <div class="trust-row" aria-label="Key capabilities">
                        <div class="trust-item">
                            <span class="trust-dot" aria-hidden="true"></span>
                            <div>
                                <strong>Custom Sizing</strong>
                                <span>Precision-cut to the inch</span>
                            </div>
                        </div>
                        <div class="trust-item">
                            <span class="trust-dot" aria-hidden="true"></span>
                            <div>
                                <strong>Commercial-Grade Materials</strong>
                                <span>Indoor, outdoor &amp; mesh stocks</span>
                            </div>
                        </div>
                        <div class="trust-item">
                            <span class="trust-dot" aria-hidden="true"></span>
                            <div>
                                <strong>Instant Pricing</strong>
                                <span>Live server-verified quotes</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="hero-media">
                    <figure class="hero-figure">
                        <img
                            src="./assets/images/hero-commercial-banner.jpg"
                            alt="Professionally printed large-format commercial vinyl banner tension-mounted in a modern exhibition space"
                            width="1280"
                            height="720"
                        >
                        <figcaption class="hero-caption">
                            <span>Commercial Exhibition Banner</span>
                            <span>Matte-Satin Vinyl &bull; Brass Grommets</span>
                        </figcaption>
                    </figure>
                </div>
            </div>
        </section>

        <!-- Configurator Progress Bar -->
        <div class="progress-bar-wrap" id="configurator">
            <div class="container">
                <ol class="step-progress" aria-label="Configuration steps">
                    <li>
                        <a href="#step-dimensions" class="progress-step is-active" data-step="dimensions">
                            <span class="progress-num">01</span>
                            <span class="progress-label">Dimensions</span>
                        </a>
                    </li>
                    <li>
                        <a href="#step-material" class="progress-step" data-step="material">
                            <span class="progress-num">02</span>
                            <span class="progress-label">Material</span>
                        </a>
                    </li>
                    <li>
                        <a href="#step-finishing" class="progress-step" data-step="finishing">
                            <span class="progress-num">03</span>
                            <span class="progress-label">Finishing</span>
                        </a>
                    </li>
                    <li>
                        <a href="#step-artwork" class="progress-step" data-step="artwork">
                            <span class="progress-num">04</span>
                            <span class="progress-label">Artwork</span>
                        </a>
                    </li>
                    <li>
                        <a href="#step-details" class="progress-step" data-step="details">
                            <span class="progress-num">05</span>
                            <span class="progress-label">Details</span>
                        </a>
                    </li>
                </ol>
            </div>
        </div>

        <!-- Two-Column Configurator Workspace -->
        <section class="configurator-section">
            <div class="container">
                <div id="globalAlert" class="alert alert-error hidden" role="alert"></div>

                <div class="configurator-layout">
                    <!-- Left Column: Configuration Steps -->
                    <form id="configuratorForm" class="config-steps" novalidate>

                        <!-- 01 Dimensions -->
                        <section class="config-block" id="step-dimensions" aria-labelledby="heading-dimensions">
                            <div class="block-header">
                                <span class="block-index">01</span>
                                <div>
                                    <h2 id="heading-dimensions">Dimensions</h2>
                                    <p class="block-desc">Enter your banner width and height in inches. Pricing is calculated from exact metric area.</p>
                                </div>
                            </div>

                            <div class="dimensions-workspace">
                                <div class="dimensions-controls">
                                    <div class="dimensions-grid">
                                        <div class="form-group">
                                            <label for="widthInput">Width</label>
                                            <div class="input-with-unit">
                                                <input
                                                    type="number"
                                                    id="widthInput"
                                                    name="width_inches"
                                                    step="0.5"
                                                    inputmode="decimal"
                                                    required
                                                    aria-describedby="widthHint widthError"
                                                >
                                                <span class="unit-tag">in</span>
                                            </div>
                                            <small class="field-hint" id="widthHint">Loading limits...</small>
                                            <small class="field-error" id="widthError" role="alert"></small>
                                        </div>

                                        <div class="form-group">
                                            <label for="heightInput">Height</label>
                                            <div class="input-with-unit">
                                                <input
                                                    type="number"
                                                    id="heightInput"
                                                    name="height_inches"
                                                    step="0.5"
                                                    inputmode="decimal"
                                                    required
                                                    aria-describedby="heightHint heightError"
                                                >
                                                <span class="unit-tag">in</span>
                                            </div>
                                            <small class="field-hint" id="heightHint">Loading limits...</small>
                                            <small class="field-error" id="heightError" role="alert"></small>
                                        </div>
                                    </div>

                                    <div class="preset-bar" aria-label="Standard banner presets">
                                        <span class="preset-label">Standard Presets</span>
                                        <div class="preset-buttons">
                                            <button type="button" class="preset-btn" data-width="48" data-height="24">48&Prime; &times; 24&Prime;</button>
                                            <button type="button" class="preset-btn" data-width="72" data-height="36">72&Prime; &times; 36&Prime;</button>
                                            <button type="button" class="preset-btn" data-width="96" data-height="48">96&Prime; &times; 48&Prime;</button>
                                            <button type="button" class="preset-btn" data-width="120" data-height="48">120&Prime; &times; 48&Prime;</button>
                                        </div>
                                    </div>
                                </div>

                                <!-- Proportional Banner Blueprint Preview -->
                                <div class="blueprint-card" aria-label="Live proportional banner preview">
                                    <div class="blueprint-top">
                                        <span class="blueprint-label">Scale Preview</span>
                                        <span class="blueprint-dims" id="previewDimsBadge">-- &times; -- in</span>
                                    </div>
                                    <div class="blueprint-stage">
                                        <div class="banner-mockup" id="bannerMockup">
                                            <span class="grommet tl" aria-hidden="true"></span>
                                            <span class="grommet tr" aria-hidden="true"></span>
                                            <span class="grommet bl" aria-hidden="true"></span>
                                            <span class="grommet br" aria-hidden="true"></span>
                                            <div class="mockup-inner">
                                                <span class="mockup-size" id="mockupSizeLabel">72&Prime; &times; 36&Prime;</span>
                                                <span class="mockup-metric" id="mockupMetricLabel">1.83 m &times; 0.91 m</span>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="blueprint-metrics">
                                        <div>
                                            <span>Surface Area</span>
                                            <strong id="previewAreaSqm">-- m&sup2;</strong>
                                        </div>
                                        <div>
                                            <span>Perimeter</span>
                                            <strong id="previewPerimeterM">-- m</strong>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <!-- 02 Material Selection -->
                        <section class="config-block" id="step-material" aria-labelledby="heading-material">
                            <div class="block-header">
                                <span class="block-index">02</span>
                                <div>
                                    <h2 id="heading-material">Material</h2>
                                    <p class="block-desc">Select a commercial print substrate. Rates are priced per square meter.</p>
                                </div>
                            </div>

                            <div id="materialsContainer" class="materials-grid" role="radiogroup" aria-label="Banner materials">
                                <div class="skeleton-card"></div>
                                <div class="skeleton-card"></div>
                            </div>
                            <small class="field-error" id="materialError" role="alert"></small>
                        </section>

                        <!-- 03 Finishing Options -->
                        <section class="config-block" id="step-finishing" aria-labelledby="heading-finishing">
                            <div class="block-header">
                                <span class="block-index">03</span>
                                <div>
                                    <h2 id="heading-finishing">Finishing</h2>
                                    <p class="block-desc">Optional edge treatments, mounting hardware, and protective coatings.</p>
                                </div>
                            </div>

                            <div id="finishingContainer" class="finishing-grid" aria-label="Finishing options">
                                <div class="skeleton-card"></div>
                                <div class="skeleton-card"></div>
                            </div>
                            <small class="field-error" id="finishingError" role="alert"></small>
                        </section>

                        <!-- 04 Artwork Upload (Preview & Validation Only) -->
                        <section class="config-block" id="step-artwork" aria-labelledby="heading-artwork">
                            <div class="block-header">
                                <span class="block-index">04</span>
                                <div>
                                    <h2 id="heading-artwork">Artwork &amp; Print Files</h2>
                                    <p class="block-desc">Attach your print-ready artwork or design guideline document for preflight.</p>
                                </div>
                            </div>

                            <div
                                id="uploadDropzone"
                                class="upload-dropzone"
                                tabindex="0"
                                role="button"
                                aria-label="Upload artwork file by clicking or dragging and dropping"
                            >
                                <input type="file" id="artworkInput" class="sr-only" aria-describedby="uploadHint uploadError">
                                <div class="upload-icon" aria-hidden="true">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                        <polyline points="17 8 12 3 7 8"/>
                                        <line x1="12" y1="3" x2="12" y2="15"/>
                                    </svg>
                                </div>
                                <p class="upload-title">Drag and drop your print file here, or <span class="upload-link">browse files</span></p>
                                <p class="upload-hint" id="uploadHint">Loading allowed formats...</p>
                            </div>

                            <div id="filePreviewCard" class="file-preview-card hidden" aria-live="polite">
                                <div class="file-info">
                                    <span class="file-badge" id="fileExtBadge">PDF</span>
                                    <div class="file-meta">
                                        <strong id="fileNameLabel">artwork.pdf</strong>
                                        <span id="fileSizeLabel">0.00 MB</span>
                                    </div>
                                </div>
                                <button type="button" class="btn-text-danger" id="removeFileBtn">Remove</button>
                            </div>

                            <small class="field-error" id="uploadError" role="alert"></small>
                            <p class="upload-preflight-note">Preflight check only &mdash; artwork will be uploaded when you submit your order.</p>
                        </section>

                        <!-- 05 Customer Details -->
                        <section class="config-block" id="step-details" aria-labelledby="heading-details">
                            <div class="block-header">
                                <span class="block-index">05</span>
                                <div>
                                    <h2 id="heading-details">Customer Details</h2>
                                    <p class="block-desc">Provide your contact information so our production team can confirm your order.</p>
                                </div>
                            </div>

                            <div class="customer-grid">
                                <div class="form-group">
                                    <label for="customerNameInput">Full Name <span class="req-star">*</span></label>
                                    <input
                                        type="text"
                                        id="customerNameInput"
                                        name="customer_name"
                                        class="text-input"
                                        maxlength="150"
                                        autocomplete="name"
                                        placeholder="e.g. Jordan Taylor"
                                        required
                                        aria-describedby="customerNameError"
                                    >
                                    <small class="field-error" id="customerNameError" role="alert"></small>
                                </div>

                                <div class="form-group">
                                    <label for="customerEmailInput">Email Address <span class="req-star">*</span></label>
                                    <input
                                        type="email"
                                        id="customerEmailInput"
                                        name="customer_email"
                                        class="text-input"
                                        maxlength="190"
                                        autocomplete="email"
                                        placeholder="e.g. jordan@company.com"
                                        required
                                        aria-describedby="customerEmailError"
                                    >
                                    <small class="field-error" id="customerEmailError" role="alert"></small>
                                </div>

                                <div class="form-group">
                                    <label for="customerPhoneInput">Phone Number <span class="req-star">*</span></label>
                                    <input
                                        type="tel"
                                        id="customerPhoneInput"
                                        name="customer_phone"
                                        class="text-input"
                                        maxlength="40"
                                        autocomplete="tel"
                                        placeholder="e.g. +1 (555) 234-5678"
                                        required
                                        aria-describedby="customerPhoneError"
                                    >
                                    <small class="field-error" id="customerPhoneError" role="alert"></small>
                                </div>

                                <div class="form-group customer-notes-group">
                                    <label for="orderNotesInput">Order Notes <span class="optional-tag">(Optional)</span></label>
                                    <textarea
                                        id="orderNotesInput"
                                        name="notes"
                                        class="text-input text-area"
                                        rows="3"
                                        maxlength="2000"
                                        placeholder="Any special finishing, color-matching, or production instructions..."
                                        aria-describedby="orderNotesError"
                                    ></textarea>
                                    <small class="field-error" id="orderNotesError" role="alert"></small>
                                </div>
                            </div>
                        </section>
                    </form>

                    <!-- Right Column: Sticky Order Summary -->
                    <aside class="summary-column" aria-label="Order summary">
                        <div class="summary-card">
                            <div class="summary-header">
                                <div>
                                    <span class="summary-eyebrow">Live Quote</span>
                                    <h3>Order Summary</h3>
                                </div>
                                <span class="quote-status" id="quoteStatusBadge">Calculating</span>
                            </div>

                            <div id="summaryErrorBox" class="summary-error hidden" role="alert"></div>

                            <div class="summary-specs">
                                <div class="spec-row">
                                    <span>Dimensions</span>
                                    <strong id="sumDimensions">--</strong>
                                </div>
                                <div class="spec-row">
                                    <span>Metric Area</span>
                                    <strong id="sumMetric">--</strong>
                                </div>
                                <div class="spec-row">
                                    <span>Material</span>
                                    <strong id="sumMaterial">--</strong>
                                </div>
                            </div>

                            <div class="summary-divider"></div>

                            <div class="summary-breakdown">
                                <div class="line-item">
                                    <span>Material Cost</span>
                                    <span id="sumMaterialCost">--</span>
                                </div>
                                <div id="sumFinishingList" class="finishing-summary-list"></div>
                                <div class="line-item subtotal-row">
                                    <span>Unit Price</span>
                                    <strong id="sumUnitPrice">--</strong>
                                </div>
                            </div>

                            <div class="summary-divider"></div>

                            <!-- Quantity Control -->
                            <div class="summary-quantity">
                                <div>
                                    <label for="quantityInput" class="qty-label">Quantity</label>
                                    <small class="field-hint" id="quantityHint">Loading limits...</small>
                                </div>
                                <div class="quantity-stepper">
                                    <button type="button" class="qty-btn" id="qtyDecrease" aria-label="Decrease quantity">&minus;</button>
                                    <input
                                        type="number"
                                        id="quantityInput"
                                        name="quantity"
                                        value="1"
                                        step="1"
                                        inputmode="numeric"
                                        required
                                        aria-describedby="quantityHint quantityError"
                                    >
                                    <button type="button" class="qty-btn" id="qtyIncrease" aria-label="Increase quantity">+</button>
                                </div>
                            </div>
                            <small class="field-error" id="quantityError" role="alert"></small>

                            <div class="summary-total-box">
                                <div class="summary-total">
                                    <span>Estimated Total</span>
                                    <strong id="sumTotalPrice">--</strong>
                                </div>
                                <span class="summary-qty-note">For <span id="sumQuantity">1</span> banner(s)</span>
                            </div>

                            <button type="button" id="continueOrderBtn" class="btn-primary btn-block btn-lg">
                                Submit Order
                            </button>

                            <div id="orderStageNotice" class="stage-notice hidden" role="status" aria-live="polite"></div>

                            <p class="summary-footnote">
                                Server-verified pricing calculated from live catalog rates.
                            </p>
                        </div>
                    </aside>
                </div>

                <!-- Order Confirmation Panel (shown after successful submission) -->
                <div id="orderConfirmationCard" class="confirmation-card hidden" role="region" aria-labelledby="confirmationHeading">
                    <div class="confirmation-header">
                        <span class="confirmation-badge">Order Confirmed</span>
                        <h2 id="confirmationHeading">Thank you! Your banner order has been received.</h2>
                        <p class="confirmation-ref">Order Reference: <strong id="confOrderNumber">--</strong></p>
                    </div>

                    <div class="confirmation-grid">
                        <div class="confirmation-section">
                            <h3>Configuration Summary</h3>
                            <dl class="conf-list">
                                <div><dt>Customer</dt><dd id="confCustomerName">--</dd></div>
                                <div><dt>Dimensions</dt><dd id="confDimensions">--</dd></div>
                                <div><dt>Material</dt><dd id="confMaterial">--</dd></div>
                                <div><dt>Finishing</dt><dd id="confFinishing">--</dd></div>
                                <div><dt>Quantity</dt><dd id="confQuantity">--</dd></div>
                                <div><dt>Artwork File</dt><dd id="confArtwork">--</dd></div>
                            </dl>
                        </div>

                        <div class="confirmation-total-panel">
                            <span>Server-Verified Total</span>
                            <strong id="confTotalPrice">--</strong>
                            <p>Please save your order reference number for production tracking.</p>
                            <button type="button" id="newOrderBtn" class="btn-secondary btn-block">Configure Another Banner</button>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <footer class="site-footer">
        <div class="container footer-inner">
            <span>&copy; <?= date('Y') ?> NOVA Large-Format Print Studio</span>
            <span>Commercial Banner Configurator</span>
        </div>
    </footer>

    <script src="./assets/js/configurator.js" defer></script>
</body>
</html>
