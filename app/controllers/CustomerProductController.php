<?php
/**
 * CustomerProductController - one medicine's page.
 *
 *   show()  GET /customer/product/{id}
 *
 * Shows price (medicines.unit_price), sellable stock, Rx or OTC, and for an
 * out-of-stock medicine the "Notify me when available" button with the
 * customer's request state. Guests may view it.
 */
class CustomerProductController extends Controller
{
    use CustomerGuestAccess;

    protected string $viewBase = 'customer';

    public function show($id): void
    {
        $this->allowGuest();

        $medicineModel = new CustomerMedicine();
        $medicine = $medicineModel->find((int) $id);

        if ($medicine === null) {
            http_response_code(404);
            $this->render('errors.404-inline', ['message' => 'Medicine not found.']);
            return;
        }

        // Has this customer already asked to be told when it is back?
        $requestPending = false;
        if (!$this->isGuest() && (int) $medicine['stock'] === 0) {
            $requestPending = (new CustomerStockRequest())->hasPending((int) Session::id(), (int) $medicine['medicine_id']);
        }

        $this->render('product.show', [
            'medicine'       => $medicine,
            'related'        => $medicineModel->related((int) $medicine['category_id'], (int) $medicine['medicine_id']),
            'requestPending' => $requestPending,
            'isGuest'        => $this->isGuest(),
        ]);
    }
}
