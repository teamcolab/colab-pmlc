/**
 * Admin JavaScript for Post Migration Link Cleanup
 *
 * @package ColabMultimedia\PostMigrationLinkCleanup
 * @since   1.0.0
 */

(function($) {
    'use strict';

    /**
     * Post Migration Link Cleanup Admin Object
     */
    var PMLCAdmin = {
        /**
         * Initialize admin functionality
         */
        init: function() {
            this.bindEvents();
            this.initProgressBars();
        },

        /**
         * Bind event handlers
         */
        bindEvents: function() {
            $(document).on('click', '.pmlc-scan-links', this.scanLinks);
            $(document).on('click', '.pmlc-generate-report', this.generateReport);
            $(document).on('click', '.pmlc-fix-link', this.fixSingleLink);
        },

        /**
         * Initialize progress bars
         */
        initProgressBars: function() {
            $('.pmlc-progress-bar').each(function() {
                var $bar = $(this);
                var percentage = $bar.data('percentage') || 0;
                $bar.animate({ width: percentage + '%' }, 1000);
            });
        },

        /**
         * Handle link scanning
         */
        scanLinks: function(e) {
            e.preventDefault();
            
            var $button = $(this);
            var originalText = $button.text();
            
            // Add loading state
            $button.prop('disabled', true)
                   .html('<span class="pmlc-spinner"></span>' + colabPmlcAdmin.strings.scanning);

            // AJAX request
            $.ajax({
                url: colabPmlcAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'pmlc_scan_links',
                    nonce: colabPmlcAdmin.nonce
                },
                success: function(response) {
                    if (response.success) {
                        PMLCAdmin.showNotice(response.data.message, 'success');
                        PMLCAdmin.updateStatistics(response.data.stats);
                    } else {
                        PMLCAdmin.showNotice(response.data.message, 'error');
                    }
                },
                error: function() {
                    PMLCAdmin.showNotice(colabPmlcAdmin.strings.error, 'error');
                },
                complete: function() {
                    $button.prop('disabled', false).text(originalText);
                }
            });
        },

        /**
         * Handle report generation
         */
        generateReport: function(e) {
            e.preventDefault();
            
            var $button = $(this);
            var originalText = $button.text();
            
            // Add loading state
            $button.prop('disabled', true)
                   .html('<span class="pmlc-spinner"></span>' + colabPmlcAdmin.strings.generating);

            // AJAX request
            $.ajax({
                url: colabPmlcAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'pmlc_generate_report',
                    nonce: colabPmlcAdmin.nonce
                },
                success: function(response) {
                    if (response.success) {
                        PMLCAdmin.showNotice(response.data.message, 'success');
                        if (response.data.download_url) {
                            window.location.href = response.data.download_url;
                        }
                    } else {
                        PMLCAdmin.showNotice(response.data.message, 'error');
                    }
                },
                error: function() {
                    PMLCAdmin.showNotice(colabPmlcAdmin.strings.error, 'error');
                },
                complete: function() {
                    $button.prop('disabled', false).text(originalText);
                }
            });
        },

        /**
         * Fix a single link
         */
        fixSingleLink: function(e) {
            e.preventDefault();
            
            var $button = $(this);
            var linkId = $button.data('link-id');
            var $row = $button.closest('tr');
            
            if (!linkId) {
                return;
            }

            // Add loading state
            $button.prop('disabled', true)
                   .html('<span class="pmlc-spinner"></span>');

            // AJAX request
            $.ajax({
                url: colabPmlcAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'pmlc_fix_link',
                    link_id: linkId,
                    nonce: colabPmlcAdmin.nonce
                },
                success: function(response) {
                    if (response.success) {
                        $row.find('.pmlc-status')
                            .removeClass('pending error')
                            .addClass('fixed')
                            .text(colabPmlcAdmin.strings.fixed);
                        $button.remove();
                        PMLCAdmin.showNotice(response.data.message, 'success');
                    } else {
                        PMLCAdmin.showNotice(response.data.message, 'error');
                        $button.prop('disabled', false).html(colabPmlcAdmin.strings.fix);
                    }
                },
                error: function() {
                    PMLCAdmin.showNotice(colabPmlcAdmin.strings.error, 'error');
                    $button.prop('disabled', false).html(colabPmlcAdmin.strings.fix);
                }
            });
        },

        /**
         * Show admin notice
         */
        showNotice: function(message, type) {
            var noticeClass = 'notice-' + (type === 'error' ? 'error' : 'success');
            var $notice = $('<div class="notice ' + noticeClass + ' is-dismissible"><p>' + message + '</p></div>');
            
            $('.wrap h1').after($notice);
            
            // Auto-dismiss after 5 seconds
            setTimeout(function() {
                $notice.fadeOut(function() {
                    $notice.remove();
                });
            }, 5000);
        },

        /**
         * Update statistics display
         */
        updateStatistics: function(stats) {
            if (stats) {
                $('.pmlc-stat-total').text(stats.total || 0);
                $('.pmlc-stat-pending').text(stats.pending || 0);
                $('.pmlc-stat-fixed').text(stats.fixed || 0);
            }
        }
    };

    // Initialize when document is ready
    $(document).ready(function() {
        PMLCAdmin.init();
    });

    // Make PMLCAdmin globally accessible
    window.PMLCAdmin = PMLCAdmin;

})(jQuery);
