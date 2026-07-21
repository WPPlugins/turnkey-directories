/* TURNKEYDIR Security Logs admin partial script. Externalized from admin/partials/security-logs.php for WordPress.org compliance. Behavior unchanged. */
jQuery(document).ready(function($) {
    // View details
    $('.tkd-view-details').click(function(e) {
        e.preventDefault();
        var details = $(this).data('details');
        
        // Format the JSON
        var formattedDetails = JSON.stringify(details, null, 2);
        
        // Display in modal
        $('#tkd-details-content').text(formattedDetails);
        $('#tkd-details-modal').css('display', 'block');
    });
    
    // Close modal
    $('.tkd-modal-close').click(function() {
        $('#tkd-details-modal').css('display', 'none');
    });
    
    // v3.0.5: confirm-before-submit guard replacing the former inline onclick
    // attribute on the Clear Logs button. Cancel prevents the form submit.
    $(document).on('click', '[data-tkd-confirm]', function(e) {
        if (!window.confirm($(this).attr('data-tkd-confirm'))) {
            e.preventDefault();
        }
    });

    // Close modal when clicking outside
    $(window).click(function(e) {
        if ($(e.target).hasClass('tkd-modal')) {
            $('.tkd-modal').css('display', 'none');
        }
    });
});
