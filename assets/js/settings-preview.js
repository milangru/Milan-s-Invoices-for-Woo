/**
 * Refreshes the invoice preview iframe on WooCommerce > Milan's Invoices.
 *
 * Copies the current (possibly unsaved) form values into a hidden form and
 * POSTs it into the preview iframe, so the preview reflects live edits.
 *
 * @package Milan_Invoices_Woo
 */
(function () {
    "use strict";

    var FIELDS = [
        "company_name",
        "company_address",
        "tax_id",
        "bank_account",
        "header_content",
        "footer_content",
    ];

    document.addEventListener("DOMContentLoaded", function () {
        var button = document.getElementById("milan-inv-refresh-preview");
        var frame = document.getElementById("milan-inv-preview-frame");
        var previewForm = document.getElementById("milan-inv-preview-form");

        if (!button || !frame || !previewForm) {
            return;
        }

        button.addEventListener("click", function () {
            // Push visual-editor content back into the underlying textareas.
            if (
                window.tinyMCE &&
                typeof window.tinyMCE.triggerSave === "function"
            ) {
                window.tinyMCE.triggerSave();
            }

            FIELDS.forEach(function (name) {
                var source = document.getElementById(name);
                var target = previewForm.elements[name];
                if (source && target) {
                    target.value = source.value;
                }
            });

            previewForm.submit();
        });
    });
})();
