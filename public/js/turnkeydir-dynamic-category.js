/**
 * TurnKey Directories — category directory page scripts (FAQ accordion).
 *
 * Extracted verbatim from the inline script block formerly in
 * public/templates/dynamic-category.php so the WordPress.org build enqueues
 * its JavaScript instead of inlining it. No per-page PHP data is needed.
 *
 * @package TURNKEYDIR
 */
document.addEventListener('DOMContentLoaded', function() {
    // FAQ toggle functionality
    const faqQuestions = document.querySelectorAll('.tkd-faq-question');

    faqQuestions.forEach(function(question) {
        question.addEventListener('click', function() {
            const faqItem = this.closest('.tkd-faq-item');
            const isActive = faqItem.classList.contains('active');

            // Close all FAQ items
            document.querySelectorAll('.tkd-faq-item').forEach(function(item) {
                item.classList.remove('active');
            });

            // Open clicked item if it wasn't already active
            if (!isActive) {
                faqItem.classList.add('active');
            }
        });

        // Add keyboard support
        question.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                this.click();
            }
        });
    });
});
