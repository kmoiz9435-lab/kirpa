(function () {
    'use strict';

    function notify(message, type) {
        if (window.TradeAxisUI && typeof window.TradeAxisUI.showToast === 'function') {
            window.TradeAxisUI.showToast(message, type);
        }
    }

    /* ----------------------------------------------------------------------
       Flash messages rendered by the controller
       ---------------------------------------------------------------------- */
    document.querySelectorAll('.js-flash-toast').forEach(function (element) {
        var message = element.getAttribute('data-message');
        if (message) {
            notify(message, element.getAttribute('data-type'));
        }
    });

    /* ----------------------------------------------------------------------
       Submit loading state
       ---------------------------------------------------------------------- */
    var productForm = document.querySelector('.js-product-form');

    if (productForm) {
        productForm.addEventListener('submit', function () {
            var button = productForm.querySelector('.js-submit-btn');
            if (!button || button.disabled) {
                return;
            }
            button.disabled = true;
            button.classList.add('is-loading');
            button.innerHTML = '<span class="spinner" aria-hidden="true"></span> Saving…';
        });
    }

    /* ----------------------------------------------------------------------
       Image preview
       ---------------------------------------------------------------------- */
    var imageInput = document.getElementById('product_image');
    var imagePreview = document.getElementById('imagePreview');
    var imageFileName = document.getElementById('imageFileName');
    var removeImage = document.querySelector('.js-remove-image');

    if (imageInput && imagePreview) {
        var placeholder = imagePreview.getAttribute('data-placeholder');

        imageInput.addEventListener('change', function () {
            var file = imageInput.files && imageInput.files[0];

            if (!file) {
                imagePreview.src = placeholder;
                if (imageFileName) {
                    imageFileName.textContent = 'No file selected';
                }
                return;
            }

            var allowed = ['image/jpeg', 'image/png', 'image/webp'];
            if (allowed.indexOf(file.type) === -1) {
                imageInput.value = '';
                notify('Please choose a JPG, PNG or WEBP image.', 'error');
                return;
            }

            if (file.size > 2 * 1024 * 1024) {
                imageInput.value = '';
                notify('The image is larger than 2 MB.', 'error');
                return;
            }

            if (removeImage) {
                removeImage.checked = false;
            }

            imagePreview.src = URL.createObjectURL(file);
            if (imageFileName) {
                imageFileName.textContent = file.name;
            }
        });
    }

    if (removeImage && imageInput && imagePreview) {
        removeImage.addEventListener('change', function () {
            if (removeImage.checked) {
                imageInput.value = '';
                imagePreview.src = imagePreview.getAttribute('data-placeholder');
                if (imageFileName) {
                    imageFileName.textContent = 'Current image will be removed';
                }
            }
        });
    }

    /* ----------------------------------------------------------------------
       Delete confirmation modal
       ---------------------------------------------------------------------- */
    var modal = document.querySelector('.js-delete-modal');

    if (modal) {
        var nameTarget = modal.querySelector('.js-delete-name');
        var confirmButton = modal.querySelector('.js-confirm-delete');
        var cancelButton = modal.querySelector('.js-cancel-delete');
        var pendingForm = null;
        var lastTrigger = null;

        function openModal(button) {
            pendingForm = document.getElementById(button.getAttribute('data-form'));
            lastTrigger = button;
            if (nameTarget) {
                nameTarget.textContent = button.getAttribute('data-name') || 'this product';
            }
            modal.hidden = false;
            document.body.classList.add('drawer-open');
            if (confirmButton) {
                confirmButton.focus();
            }
        }

        function closeModal() {
            modal.hidden = true;
            pendingForm = null;
            document.body.classList.remove('drawer-open');
            if (lastTrigger) {
                lastTrigger.focus();
            }
        }

        document.querySelectorAll('.js-delete-product').forEach(function (button) {
            button.addEventListener('click', function (event) {
                event.preventDefault();
                openModal(button);
            });
        });

        if (cancelButton) {
            cancelButton.addEventListener('click', closeModal);
        }

        modal.addEventListener('click', function (event) {
            if (event.target === modal) {
                closeModal();
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !modal.hidden) {
                closeModal();
            }
        });

        if (confirmButton) {
            confirmButton.addEventListener('click', function () {
                if (pendingForm) {
                    pendingForm.submit();
                }
            });
        }
    }

    /* ----------------------------------------------------------------------
       Filters: submit when a dropdown selection changes
       ---------------------------------------------------------------------- */
    var filterForm = document.getElementById('productFilters');

    if (filterForm) {
        filterForm.querySelectorAll('.js-auto-submit').forEach(function (select) {
            select.addEventListener('change', function () {
                filterForm.submit();
            });
        });
    }
})();
