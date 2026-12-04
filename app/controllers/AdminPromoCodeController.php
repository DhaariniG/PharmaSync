<?php
/** Admin-only promotion management. All writes are POST + CSRF protected. */
class AdminPromoCodeController extends AdminBaseController
{
    public function index(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);
        $this->render('promo-codes/index', [
            'promos' => (new PromoCode())->allForAdmin(),
            'page_title' => 'Promo Code Management', 'active_page' => 'promo-codes', 'page_css' => 'promo-codes.css',
        ]);
    }

    public function detail(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);
        $model = new PromoCode();
        $promo = $model->findCode($this->text('code'));
        if ($promo === null) { $this->notFound(); return; }
        $summary = $model->usageSummary($promo['code']);
        $total = (int) $summary['order_count'];
        $pages = max(1, (int) ceil($total / 20));
        $page = $this->pageNumber($pages);
        $this->render('promo-codes/detail', [
            'promo' => $promo, 'summary' => $summary, 'history' => $model->usageHistory($promo['code'], ($page - 1) * 20),
            'page' => $page, 'pages' => $pages, 'total' => $total, 'per_page' => 20,
            'page_title' => 'Promo Code Details', 'active_page' => 'promo-codes', 'page_css' => 'promo-codes.css',
        ]);
    }

    public function create(): void { $this->save(false); }
    public function update(): void { $this->save(true); }

    private function save(bool $editing): void
    {
        $this->requireRole(Status::ROLE_ADMIN);
        $this->verifyCsrf();
        $input = [];
        foreach (['code', 'discount_pct', 'starts_on', 'expires_on', 'usage_limit', 'active'] as $field) {
            $value = $_POST[$field] ?? '';
            $input[$field] = is_string($value) ? $value : '';
        }
        $back = $editing ? '/admin/promo-codes/detail?code=' . rawurlencode($input['code']) : '/admin/promo-codes';
        try {
            $details = PromoCode::validateDetails($input);
            $model = new PromoCode();
            if ($editing) $model->updateCode($details); else $model->createCode($details);
            (new AuditLog())->record($editing ? Status::ACTION_UPDATE : Status::ACTION_CREATE, Status::MODULE_ORDER,
                ($editing ? 'Updated' : 'Created') . ' promo ' . $details['code'] . ': ' . json_encode($details));
            $this->flash('success', $editing ? 'Promo code updated.' : 'Promo code created.');
            $back = '/admin/promo-codes/detail?code=' . rawurlencode($details['code']);
        } catch (DomainException $e) {
            $this->flash('error', $e->getMessage());
        } catch (Throwable $e) {
            error_log('Promo save: ' . $e->getMessage());
            $this->flash('error', 'The promo code could not be saved. Please try again.');
        }
        $this->redirect($back);
    }

    public function toggle(): void { $this->mutate(false); }
    public function delete(): void { $this->mutate(true); }

    private function mutate(bool $delete): void
    {
        $this->requireRole(Status::ROLE_ADMIN);
        $this->verifyCsrf();
        $code = is_string($_POST['code'] ?? null) ? strtoupper(trim($_POST['code'])) : '';
        try {
            $model = new PromoCode();
            if ($delete) {
                $model->deleteCode($code);
                $description = 'Deleted promo ' . $code;
            } else {
                $active = $_POST['active'] ?? '';
                if (!in_array($active, ['0', '1'], true)) throw new DomainException('Invalid activation status.');
                $model->setActive($code, $active === '1');
                $description = ($active === '1' ? 'Activated' : 'Deactivated') . ' promo ' . $code;
            }
            (new AuditLog())->record($delete ? Status::ACTION_DELETE : Status::ACTION_UPDATE, Status::MODULE_ORDER, $description);
            $this->flash('success', $description . '.');
        } catch (DomainException $e) {
            $this->flash('error', $e->getMessage());
        } catch (Throwable $e) {
            error_log('Promo action: ' . $e->getMessage());
            $this->flash('error', 'The promo code could not be changed. Please try again.');
        }
        $this->redirect('/admin/promo-codes');
    }
}
