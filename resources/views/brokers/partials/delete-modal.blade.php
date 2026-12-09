<div class="modal-backdrop js-delete-modal" hidden>
    <div class="confirm-modal" role="dialog" aria-modal="true" aria-labelledby="deleteModalTitle" aria-describedby="deleteModalDescription">
        <div class="confirm-modal-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" />
                <line x1="12" y1="9" x2="12" y2="13" />
                <line x1="12" y1="17" x2="12.01" y2="17" />
            </svg>
        </div>
        <h2 class="confirm-modal-title" id="deleteModalTitle">Delete broker?</h2>
        <p class="confirm-modal-text" id="deleteModalDescription">
            <strong class="js-delete-name"></strong> will be permanently removed. Brokers with linked deals, commissions, or payouts cannot be deleted — set them to inactive instead.
        </p>
        <div class="confirm-modal-actions">
            <button type="button" class="btn btn-outline js-cancel-delete">Cancel</button>
            <button type="button" class="btn btn-danger js-confirm-delete">Delete broker</button>
        </div>
    </div>
</div>
