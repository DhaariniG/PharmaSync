<?php
/*
 * Catalog / search links. Include this at the top of the page, before
 * catalog-filters.php, catalog-toolbar.php and pagination.php.
 *
 * Expects:  $formAction  full URL of the page, e.g. url('/customer/catalog')
 *           $filters     from CustomerCatalogController::filters()
 *
 * Gives:    $filterUrl(['type' => 'rx'])  the current page with those
 *           filters changed and every other filter kept. Pass null to
 *           remove one: $filterUrl(['category' => null]).
 *           Changing any filter goes back to page 1; only a change of
 *           'page' itself keeps you on another page.
 *           $hasFilters  true when a category, type or in-stock filter is on.
 */
$filterUrl = function (array $changes = []) use ($formAction, $filters): string {
    $params = $filters;

    // A new filter means a new list, so start again at page 1.
    if (!array_key_exists('page', $changes)) {
        $params['page'] = 1;
    }
    $params = array_merge($params, $changes);

    // The in-stock toggle travels as in_stock=1.
    $params['in_stock'] = !empty($params['in_stock']) ? '1' : null;

    // Leave out empty fields and the defaults, so links stay short.
    if (($params['sort'] ?? 'name') === 'name') {
        $params['sort'] = null;
    }
    if ((int) ($params['page'] ?? 1) <= 1) {
        $params['page'] = null;
    }
    $params = array_filter($params, fn($value) => $value !== null && $value !== '');

    $query = http_build_query($params);
    return $formAction . ($query !== '' ? '?' . $query : '');
};

$hasFilters = $filters['category'] !== null
    || $filters['type'] !== ''
    || $filters['in_stock'];
