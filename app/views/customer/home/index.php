<?php
/**
 * Public landing page - the first page anyone sees at the site address.
 *
 * Open to guests. Shop links (catalog, product, cart) work without an
 * account; "Upload a prescription" goes through the login page and comes
 * back to the upload form afterwards.
 *
 * Variables: $user (null for guests), $categories, $topSelling, $popular,
 *            $available, $suggestions, $cartCount, $flash
 */
$user      = $user ?? null;
$flash     = $flash ?? [];
$cartCount = (int) ($cartCount ?? 0);
$auth      = '/' . AUTH_SLUG;

// The three medicine lists, each with its title. All come from the database.
$homeSections = [
    ['title' => 'Top selling',    'items' => $topSelling],
    ['title' => 'Popular',        'items' => $popular],
    ['title' => 'Available now',  'items' => $available],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>PharmaSync Pharmacy - medicines, prescriptions and delivery in Colombo</title>
    <meta name="description" content="Browse medicines, upload a prescription for a pharmacist to check, and get it delivered or ready for pickup at <?= e(STORE_ADDRESS) ?>.">
    <?php require APP_PATH . '/views/partials/shared_head.php'; ?>
    <link rel="stylesheet" href="<?= role_css(Status::ROLE_CUSTOMER, 'style.css') ?>">
    <link rel="stylesheet" href="<?= role_css(Status::ROLE_CUSTOMER, 'landing.css') ?>">
</head>
<body class="lp">

<a class="lp-skip" href="#main">Skip to content</a>

<!-- ============ Top bar ============ -->
<header class="lp-nav">
    <div class="lp-wrap lp-nav-inner">
        <a href="<?= url('/') ?>" class="lp-brand" aria-label="PharmaSync home">
            <span class="lp-brand-mark"><?= icon('plus') ?></span>
            PharmaSync
        </a>

        <nav class="lp-nav-links" aria-label="Main">
            <a href="<?= url('/customer/catalog') ?>">Medicines</a>
            <a href="<?= url('/customer/prescription/upload') ?>">Upload a prescription</a>
        </nav>

        <div class="lp-nav-actions">
            <a href="<?= url('/customer/cart') ?>" class="lp-cart" aria-label="Cart, <?= $cartCount ?> item<?= $cartCount === 1 ? '' : 's' ?>">
                <?= icon('shopping-cart') ?>
                <?php if ($cartCount > 0): ?><span class="lp-cart-count"><?= $cartCount ?></span><?php endif; ?>
            </a>
            <?php if ($user): ?>
                <a href="<?= url('/customer/dashboard') ?>" class="btn btn-ps-primary btn-sm">My dashboard</a>
            <?php else: ?>
                <a href="<?= url($auth . '/login') ?>" class="btn btn-ps-outline btn-sm">Log in</a>
                <a href="<?= url($auth . '/register') ?>" class="btn btn-ps-primary btn-sm lp-hide-sm">Create account</a>
            <?php endif; ?>
        </div>
    </div>
</header>

<?php foreach ($flash as $type => $message): ?>
    <div class="lp-flash lp-flash-<?= $type === 'error' ? 'error' : 'ok' ?>" role="status"><?= e($message) ?></div>
<?php endforeach; ?>

<main id="main">

    <!-- ============ Hero ============ -->
    <section class="lp-hero">
        <div class="lp-wrap lp-hero-grid">
            <div class="lp-hero-copy">
                <h1>Care Made Simple, <span>Medicines Made Fast.</span></h1>
                <p class="lp-lead">
                    Check live stock availability, upload prescriptions for instant verification,
                    and enjoy friendly doorstep delivery from licensed pharmacists.
                </p>

                <form class="lp-search" action="<?= url('/customer/search') ?>" method="get" role="search">
                    <label for="lp-q" class="lp-sr">Search medicines</label>
                    <?= icon('search', 'lp-search-icon') ?>
                    <div class="lp-search-field">
                        <input id="lp-q" type="search" name="q" placeholder="Search medicines, e.g. Paracetamol" autocomplete="off" data-suggest data-product-url="<?= e(url('/customer/product/')) ?>">
                        <ul class="ps-suggest" hidden></ul>
                    </div>
                    <button type="submit" class="btn btn-ps-primary">Search</button>
                </form>

                <div class="lp-hero-actions">
                    <a href="<?= url('/customer/prescription/upload') ?>" class="btn btn-ps-primary"><?= icon('file-up', 'me-2') ?>Upload Prescription</a>
                    <a href="#services" class="btn btn-ps-outline"><?= icon('shield-check', 'me-2') ?>Explore Services</a>
                </div>
            </div>

            <!-- Decorative: how a prescription moves through review (no real data) -->
            <figure class="lp-slip" aria-label="How a prescription moves through review">
                <div class="lp-slip-paper">
                    <div class="lp-slip-head">
                        <span class="lp-rx">R<span>x</span></span>
                        <div>
                            <div class="lp-slip-title">Your prescription</div>
                            <div class="lp-slip-sub">A photo or PDF, uploaded online</div>
                        </div>
                    </div>

                    <ul class="lp-slip-lines">
                        <li><span>Each medicine</span><span>checked</span></li>
                        <li><span>Dose and quantity</span><span>confirmed</span></li>
                        <li><span>Valid for</span><span>24 hours</span></li>
                    </ul>

                    <ol class="lp-slip-steps">
                        <li class="done"><?= icon('check') ?><span>Uploaded</span></li>
                        <li class="done"><?= icon('check') ?><span>Pharmacist checked</span></li>
                        <li class="now"><?= icon('package') ?><span>Being prepared</span></li>
                    </ol>

                    <div class="lp-stamp" aria-hidden="true">
                        <span>Checked</span>
                        <small>Pharmacist</small>
                    </div>
                </div>
                <figcaption class="lp-slip-note">
                    <?= icon('shield-check') ?>
                    A pharmacist checks every prescription before anything is prepared.
                </figcaption>
            </figure>
        </div>
    </section>

    <!-- ============ Services ============ -->
    <section id="services" class="lp-services" aria-labelledby="lp-services-title">
        <div class="lp-wrap">
            <h2 id="lp-services-title" class="lp-h2">Healthcare built around you</h2>
            <div class="lp-service-grid">
                <div class="lp-service-card">
                    <span class="lp-service-icon"><?= icon('scroll-text') ?></span>
                    <h3>Prescription Verification</h3>
                    <p>Upload doctor slips or digital prescriptions. Our qualified pharmacists review and prepare your order promptly.</p>
                </div>
                <div class="lp-service-card">
                    <span class="lp-service-icon"><?= icon('search') ?></span>
                    <h3>Live Inventory Check</h3>
                    <p>Never worry about availability. Check live stock and same-medicine alternates before you order, or ask to be told when it is back.</p>
                </div>
                <div class="lp-service-card">
                    <span class="lp-service-icon"><?= icon('truck') ?></span>
                    <h3>Safe Doorstep Delivery</h3>
                    <p>Temperature-managed packaging and verified delivery partners ensure your health orders arrive in perfect condition.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- ============ Categories ============ -->
    <section class="lp-cats" aria-labelledby="lp-cats-title">
        <div class="lp-wrap">
            <h2 id="lp-cats-title" class="lp-h2">Shop by need</h2>
            <ul class="lp-cat-list">
                <?php foreach ($categories as $id => $name): ?>
                    <li>
                        <a href="<?= url('/customer/catalog?category=' . (int) $id) ?>">
                            <span class="lp-cat-icon"><?= icon('pill') ?></span>
                            <?= e($name) ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </section>

    <!-- ============ Top selling / Popular / Available ============ -->
    <?php foreach ($homeSections as $index => $section): ?>
    <section class="lp-popular" aria-labelledby="lp-list-<?= $index ?>">
        <div class="lp-wrap">
            <div class="lp-section-head">
                <h2 id="lp-list-<?= $index ?>" class="lp-h2"><?= e($section['title']) ?></h2>
                <a href="<?= e(url('/customer/catalog')) ?>" class="lp-link-strong">See all medicines</a>
            </div>

            <?php if (empty($section['items'])): ?>
                <p class="lp-note"><?= icon('info') ?><span>No medicines to show here yet.</span></p>
            <?php else: ?>
                <div class="lp-cards">
                    <?php foreach ($section['items'] as $m): ?>
                        <div class="lp-card-cell"><?php require __DIR__ . '/../partials/medicine-card.php'; ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>
    <?php endforeach; ?>

    <section class="lp-popular" aria-label="About prescription medicines">
        <div class="lp-wrap">
            <p class="lp-note">
                <?= icon('info') ?>
                <span>Medicines marked <strong>Rx</strong> need an approved prescription at checkout.
                Over-the-counter (OTC) medicines need no prescription.</span>
            </p>
        </div>
    </section>

    <!-- ============ How a prescription order works ============ -->
    <section class="lp-how" aria-labelledby="lp-how-title">
        <div class="lp-wrap">
            <h2 id="lp-how-title" class="lp-h2">How a prescription order works</h2>
            <ol class="lp-steps">
                <li>
                    <span class="lp-step-no">1</span>
                    <h3>Upload your prescription</h3>
                    <p>A clear photo or a PDF. You can order for yourself or a family member.</p>
                </li>
                <li>
                    <span class="lp-step-no">2</span>
                    <h3>A pharmacist checks it</h3>
                    <p>We confirm the medicines and doses. If something is out of stock, the pharmacist contacts you.</p>
                </li>
                <li>
                    <span class="lp-step-no">3</span>
                    <h3>Delivery or pickup</h3>
                    <p>Free home delivery, or pickup at the counter about <?= (int) STORE_PICKUP_PREP_HOURS ?> hours after the pharmacist approves it. You choose how to pay at checkout.</p>
                </li>
            </ol>
            <a href="<?= url('/customer/prescription/upload') ?>" class="btn btn-ps-primary lp-how-cta"><?= icon('file-up', 'me-2') ?>Upload a prescription</a>
        </div>
    </section>

    <!-- ============ Visit the store ============ -->
    <section class="lp-store" aria-labelledby="lp-store-title">
        <div class="lp-wrap lp-store-grid">
            <div>
                <h2 id="lp-store-title"><?= e(STORE_NAME) ?></h2>
                <p>Order online and collect at the counter, or just walk in.</p>
            </div>
            <dl class="lp-store-facts">
                <div><dt><?= icon('map-pin') ?>Address</dt><dd><?= e(STORE_ADDRESS) ?></dd></div>
                <div><dt><?= icon('clock') ?>Opening hours</dt><dd><?= e(str_replace(' | ', "\n", STORE_HOURS)) ?></dd></div>
                <div><dt><?= icon('phone') ?>Phone</dt><dd><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', STORE_PHONE)) ?>"><?= e(STORE_PHONE) ?></a></dd></div>
            </dl>
        </div>
    </section>
</main>

<footer class="lp-footer">
    <div class="lp-wrap lp-footer-contact">
        <span><?= icon('phone') ?> <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', STORE_PHONE)) ?>"><?= e(STORE_PHONE) ?></a></span>
        <span><?= icon('mail') ?> <a href="mailto:support@pharmasync.test">support@pharmasync.test</a></span>
        <span><?= icon('map-pin') ?> <?= e(STORE_ADDRESS) ?></span>
    </div>
    <div class="lp-wrap lp-footer-inner">
        <span>&copy; <?= date('Y') ?> PharmaSync. All rights reserved.</span>
        <a href="<?= url($auth . '/login') ?>" class="lp-staff">Sign In</a>
    </div>
</footer>

<?php // Medicine names for the search box. JSON_HEX_* keeps names from breaking out of the tag. ?>
<script type="application/json" id="medicineSuggestions"><?= json_encode($suggestions, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script src="<?= e(asset('assets/js/search-suggest.js')) ?>"></script>

</body>
</html>
