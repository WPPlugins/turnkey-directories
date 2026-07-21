/**
 * TurnKey Directories - async font loader (non render-blocking).
 *
 * Extracted from the inline wp_head script formerly in
 * includes/class-turnkeydir-performance-optimizer.php so the WordPress.org build
 * enqueues its JS. Font settings + a debug flag arrive via wp_add_inline_script
 * as window.turnkeydirFontLoader.
 *
 * @package TURNKEYDIR
 */
(function() {
    var d = window.turnkeydirFontLoader || {};
    var fontFamily = d.fontFamily || 'Inter';
    var fontWeight = d.fontWeight || '400';
    var fontStyle = d.fontStyle || 'normal';

    // Check if CSS Font Loading API is supported
    if ('fonts' in document) {
        var fontSpec = fontWeight + ' 16px "' + fontFamily + '"';
        var fontSpecItalic = fontWeight + ' italic 16px "' + fontFamily + '"';

        var loadPromises = [
            document.fonts.load(fontSpec),
            document.fonts.load('400 16px "' + fontFamily + '"'),
            document.fonts.load('600 16px "' + fontFamily + '"'),
            document.fonts.load('700 16px "' + fontFamily + '"')
        ];

        // Add italic variant if italic is enabled
        if (fontStyle === 'italic') {
            loadPromises.push(document.fonts.load(fontSpecItalic));
        }

        Promise.all(loadPromises).then(function() {
            document.documentElement.classList.add('fonts-loaded');
        }).catch(function(err) {
            // Font loading failed - silently continue with fallback. Only log in debug mode.
            if (d.debug) {
                console.warn('Font loading failed:', err);
            }
            // Still add class for fallback
            document.documentElement.classList.add('fonts-loaded');
        });
    } else {
        // Fallback for browsers without Font Loading API
        document.documentElement.classList.add('fonts-loaded');
    }
})();
