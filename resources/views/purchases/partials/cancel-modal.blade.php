<div class="modal-backdrop js-cancel-modal" hidden>
    <div class="confirm-modal" role="dialog" aria-modal="true" aria-labelledby="cancelModalTitle" aria-describedby="cancelModalDescription">
        <div class="confirm-modal-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" />
                <line x1="12" y1="9" x2="12" y2="13" />
                <line x1="12" y1="17" x2="12.01" y2="17" />
            </svg>
        </div>
        <h2 class="confirm-modal-title" id="cancelModalTitle">Cancel purchase?</h2>
        <p class="confirm-modal-text" id="cancelModalDescription">
            Invoice <strong class="js-cancel-invoice"></strong> will be marked cancelled and its stock effect will be reversed with a ledger movement. This cannot be undone.
        </p>
        <div class="confirm-modal-actions">
            <button type="button" class="btn btn-outline js-cancel-dismiss">Keep purchase</button>
            <button type="button" class="btn btn-danger js-cancel-confirm">Cancel purchase</button>
        </div>
    </div>
</div>
