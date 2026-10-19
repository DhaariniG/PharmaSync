<?php
/**
 * CustomerCatalogController - browsing the shop (CustomerMedicine model).
 *
 *   index()      GET /customer/catalog          all Active medicines, with filters
 *   search()     GET /customer/search?q=        the same list for a search word
 *   alternate()  GET /customer/alternate/{id}   in-stock medicines with the same generic name
 *
 * Filters (all in the URL, so links and paging keep them):
 *   q, category, type (otc / rx), in_stock (1), sort (name / price_asc /
 *   price_desc), page. 12 medicines per page.
 * Guests may browse; staff are sent to their own dashboard.
 */
class CustomerCatalogController extends Controller
{
    use CustomerGuestAccess;

    protected string $viewBase = 'customer';

    public function index(): void
    {
        $this->allowGuest();

        $this->render('catalog.index', $this->listData($this->filters()));
    }

    public function search(): void
    {
        $this->allowGuest();

        $filters = $this->filters();
        if ($filters['q'] === '') {
            $this->redirect('/customer/catalog');
        }

        $data = $this->listData($filters);

        // Nothing matched: offer the popular medicines instead.
        $data['suggested'] = $data['total'] === 0 ? (new CustomerMedicine())->popular(4) : [];

        $this->render('catalog.search', $data);
    }

    public function alternate($id): void
    {
        $this->allowGuest();

        $medicineModel = new CustomerMedicine();
        $original = $medicineModel->find((int) $id);

        if ($original === null) {
            http_response_code(404);
            $this->render('errors.404-inline', ['message' => 'Medicine not found.']);
            return;
        }

        $this->render('catalog.alternate', [
            'original'   => $original,
            'alternates' => $medicineModel->alternatesFor((int) $id),
        ]);
    }

    /* ------------------------------------------------------------------ */

    /** Everything the catalog and search pages show for these filters. */
    private function listData(array $filters): array
    {
        $medicineModel = new CustomerMedicine();

        $total = $medicineModel->count($filters);
        $pages = max(1, (int) ceil($total / CustomerMedicine::PER_PAGE));

        // A page number past the end shows the last page.
        $filters['page'] = min($filters['page'], $pages);
        $offset = ($filters['page'] - 1) * CustomerMedicine::PER_PAGE;

        return [
            'items'          => $medicineModel->list($filters, CustomerMedicine::PER_PAGE, $offset),
            'total'          => $total,
            'pages'          => $pages,
            'filters'        => $filters,
            'categories'     => $medicineModel->categories(),
            'categoryCounts' => $medicineModel->categoryCounts($filters),
        ];
    }

    /** Every filter from the URL, cleaned. Unknown values fall back to the default. */
    private function filters(): array
    {
        $q = mb_substr($this->scalar('q'), 0, 100);

        $category = (int) $this->scalar('category');
        if ($category < 1) {
            $category = null;
        }

        $type = $this->scalar('type');
        if (!in_array($type, CustomerMedicine::TYPES, true)) {
            $type = '';
        }

        $sort = $this->scalar('sort', 'name');
        if (!in_array($sort, CustomerMedicine::SORTS, true)) {
            $sort = 'name';
        }

        return [
            'q'        => $q,
            'category' => $category,
            'type'     => $type,
            'in_stock' => $this->scalar('in_stock') === '1',
            'sort'     => $sort,
            'page'     => max(1, (int) $this->scalar('page', '1')),
        ];
    }

    /** One GET field as trimmed text. Arrays (?q[]=x) are ignored. */
    private function scalar(string $key, string $default = ''): string
    {
        $value = $this->input($key, $default);
        return is_scalar($value) ? trim((string) $value) : $default;
    }
}
