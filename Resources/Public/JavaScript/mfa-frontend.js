/**
 * SA MFA Frontend - JavaScript
 * Multi-Factor Authentication for TYPO3 v11 Frontend
 *
 * @package SASolutions\SaMfaFrontend
 */

(function() {
    'use strict';

    /**
     * Initialize MFA code input functionality
     */
    function initCodeInput() {
        var codeInputs = document.querySelectorAll('.code-input, #code');

        codeInputs.forEach(function(codeInput) {
            if (!codeInput) return;

            // Auto-clean input - only allow digits
            codeInput.addEventListener('input', function(e) {
                // Remove all non-digit characters
                var cleaned = this.value.replace(/[^0-9]/g, '');

                // Limit to 6 digits
                if (cleaned.length > 6) {
                    cleaned = cleaned.substring(0, 6);
                }

                this.value = cleaned;
            });

            // Prevent paste of non-numeric content
            codeInput.addEventListener('paste', function(e) {
                var pastedData = (e.clipboardData || window.clipboardData).getData('text');
                var cleaned = pastedData.replace(/[^0-9]/g, '');

                if (cleaned.length > 6) {
                    cleaned = cleaned.substring(0, 6);
                }

                // Only prevent default if we need to modify the data
                if (pastedData !== cleaned) {
                    e.preventDefault();
                    this.value = cleaned;
                }
            });

            // Auto-submit when 6 digits are entered (optional - disabled by default)
            // Uncomment to enable auto-submit
            /*
            codeInput.addEventListener('input', function(e) {
                if (this.value.length === 6) {
                    var form = this.closest('form');
                    if (form) {
                        form.submit();
                    }
                }
            });
            */
        });
    }

    /**
     * Auto-focus on code input when page loads
     */
    function initAutoFocus() {
        var codeInput = document.querySelector('.code-input, #code');
        if (codeInput) {
            codeInput.focus();
        }
    }

    /**
     * Initialize all MFA frontend functionality
     */
    function init() {
        initCodeInput();
        initAutoFocus();
    }

    // Initialize when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
