<?php
/*
 * Upload a prescription. Expects: $members (the customer's family
 * members, the account holder first). One file: JPG, PNG or PDF, max 5 MB.
 */
?>
<nav aria-label="breadcrumb">
  <ol class="crumbs small">
    <li class="crumb"><a href="<?= e(url('/customer/prescriptions')) ?>">My Prescriptions</a></li>
    <li class="crumb active">Upload</li>
  </ol>
</nav>

<div class="row g-4">
  <div class="col-lg-7">
    <div class="ps-card p-4">
      <h4 class="bold mb-1">Upload a prescription</h4>
      <p class="muted mb-4">A pharmacist checks it. Once it is approved you can order the prescription medicines for 24 hours.</p>

      <form method="POST" action="<?= e(url('/customer/prescription/upload')) ?>" enctype="multipart/form-data">
        <?= csrf_field() ?>

        <label class="field-label semibold" for="memberId">Who is this prescription for?</label>
        <select name="member_id" id="memberId" class="field mb-3" required>
          <?php foreach ($members as $m): ?>
            <option value="<?= (int) $m['id'] ?>">
              <?= e($m['relationship'] === Status::RELATIONSHIP_SELF ? 'Myself (' . $m['name'] . ')' : $m['name'] . ' (' . $m['relationship'] . ')') ?>
            </option>
          <?php endforeach; ?>
        </select>
        <p class="muted small mb-3">Ordering for someone else? <a href="<?= e(url('/customer/profile')) ?>">Add a family member</a> first.</p>

        <label class="field-label semibold" for="rxFile">Prescription file</label>
        <input type="file" name="prescription_file" id="rxFile" class="field mb-1" accept=".jpg,.jpeg,.png,.pdf" required>
        <p class="muted small mb-3">One file: JPG, PNG or PDF, at most 5 MB.</p>

        <label class="field-label semibold" for="rxNotes">Note for the pharmacist (optional)</label>
        <textarea name="customer_notes" id="rxNotes" class="field mb-3" maxlength="500" placeholder="For example: Dr. Silva, written on 2 October"></textarea>

        <button type="submit" class="btn btn-ps-primary"><?= icon('upload', 'me-1') ?>Upload prescription</button>
      </form>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="ps-card p-4">
      <h6 class="bold mb-3">What happens next</h6>
      <ol class="small mb-0">
        <li class="mb-2">A pharmacist reviews your prescription.</li>
        <li class="mb-2">If it is approved, it is valid for 24 hours.</li>
        <li class="mb-2">Add the prescription medicines to your cart and choose this prescription at checkout.</li>
        <li>If it is rejected, the pharmacist's note tells you why.</li>
      </ol>
    </div>
  </div>
</div>
