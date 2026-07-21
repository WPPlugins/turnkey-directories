/**
 * TurnKey Directories - dismissible admin-notice handler.
 *
 * Extracted from the inline script formerly in
 * includes/class-turnkeydir-admin-notice.php so the WordPress.org build enqueues its
 * JS. The nonce / ajax URL / action arrive via wp_add_inline_script as
 * window.turnkeydirAdminNotice. No-ops when no TURNKEYDIR notices are present.
 *
 * @package TURNKEYDIR
 */
(function () {
    var d = window.turnkeydirAdminNotice || {};
    var nonce  = d.nonce || '';
    var url    = d.url || '';
    var action = d.action || '';
    document.querySelectorAll('div.notice.is-dismissible[data-tkd-notice-id]').forEach(function (el) {
        el.addEventListener('click', function (e) {
            if (!e.target.classList || !e.target.classList.contains('notice-dismiss')) {
                return;
            }
            var id = el.getAttribute('data-tkd-notice-id');
            var body = new FormData();
            body.append('action', action);
            body.append('nonce', nonce);
            body.append('notice_id', id);
            fetch(url, { method: 'POST', credentials: 'same-origin', body: body });
        });
    });
})();
