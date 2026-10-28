/**
 * TurnKey Directories - state directory page scripts.
 *
 * Extracted from the inline script block formerly in dynamic-state.php so the
 * WordPress.org build enqueues its JS. Per-page data arrives via
 * wp_localize_script as the global TURNKEYDIR_StatePage (see dynamic-state.php).
 *
 * @package TURNKEYDIR
 */
(function () {
'use strict';
// Translated UI text (keys are the English strings; see turnkeydir_js_i18n_strings() in PHP).
var tkdT = function (text) {
    var dict = window.turnkeydirI18n;
    var out = (dict && typeof dict[text] === 'string') ? dict[text] : text;
    var args = Array.prototype.slice.call(arguments, 1), i = 0;
    return args.length ? out.replace(/%(?:(\d+)\$)?s/g, function (m, n) {
        var v = n ? args[n - 1] : args[i++];
        return v === undefined ? m : String(v);
    }) : out;
};

// Stat count-up animation comes from turnkeydir-shared-functions.js.

/**
 * Copy page URL to clipboard with notification
 */
function copyPageUrl(url) {
    if (navigator.clipboard) {
        navigator.clipboard.writeText(url).then(() => {
            showNotification(tkdT('Page URL copied to clipboard!'), 'success');
        }).catch(() => {
            fallbackCopyUrl(url);
        });
    } else {
        fallbackCopyUrl(url);
    }
}

function fallbackCopyUrl(url) {
    // Create a temporary input element
    const tempInput = document.createElement('input');
    tempInput.value = url;
    document.body.appendChild(tempInput);
    tempInput.select();

    try {
        document.execCommand('copy');
        showNotification(tkdT('Page URL copied to clipboard!'), 'success');
    } catch (err) {
        showNotification(tkdT('Failed to copy URL. Please copy manually: %s', url), 'error');
    }

    document.body.removeChild(tempInput);
}

function showNotification(message, type = 'info') {
    // Create notification element
    const notification = document.createElement('div');
    notification.className = `tkd-notification tkd-notification-${type}`;
    notification.innerHTML = `
        <div class="tkd-notification-content">
            <i class="fas ${type === 'success' ? 'fa-check-circle' : type === 'error' ? 'fa-exclamation-circle' : 'fa-info-circle'}"></i>
            <span>${message}</span>
        </div>
    `;
    
    // Add styles if not already added
    if (!document.querySelector('#tkd-notification-styles')) {
        const style = document.createElement('style');
        style.id = 'tkd-notification-styles';
        style.textContent = `
            .tkd-notification {
                position: fixed;
                top: 20px;
                right: 20px;
                z-index: 10000;
                padding: 1rem 1.5rem;
                border-radius: 12px;
                color: white;
                font-weight: 600;
                font-size: 0.9rem;
                box-shadow: 0 8px 32px rgba(0, 0, 0, 0.3);
                backdrop-filter: none;
                animation: slideInRight 0.3s ease;
                max-width: 350px;
                word-wrap: break-word;
            }
            .tkd-notification-success {
                background: linear-gradient(135deg, rgba(16, 185, 129, 0.9), rgba(16, 185, 129, 0.7));
                border: 1px solid rgba(16, 185, 129, 0.5);
            }
            .tkd-notification-error {
                background: linear-gradient(135deg, rgba(239, 68, 68, 0.9), rgba(239, 68, 68, 0.7));
                border: 1px solid rgba(239, 68, 68, 0.5);
            }
            .tkd-notification-info {
                background: linear-gradient(135deg, rgba(59, 130, 246, 0.9), rgba(59, 130, 246, 0.7));
                border: 1px solid rgba(59, 130, 246, 0.5);
            }
            .tkd-notification-content {
                display: flex;
                align-items: center;
                gap: 0.75rem;
            }
            @keyframes slideInRight {
                from {
                    transform: translateX(100%);
                    opacity: 0;
                }
                to {
                    transform: translateX(0);
                    opacity: 1;
                }
            }
            @keyframes slideOutRight {
                from {
                    transform: translateX(0);
                    opacity: 1;
                }
                to {
                    transform: translateX(100%);
                    opacity: 0;
                }
            }
        `;
        document.head.appendChild(style);
    }
    
    // Add to page
    document.body.appendChild(notification);
    
    // Auto remove after 4 seconds
    setTimeout(() => {
        notification.style.animation = 'slideOutRight 0.3s ease';
        setTimeout(() => {
            if (notification.parentNode) {
                notification.parentNode.removeChild(notification);
            }
        }, 300);
    }, 4000);
}

// Handle unavailable actions (for disabled buttons)
function handleUnavailableAction(actionType) {
    const messages = {
        'phone': tkdT('Phone number not available for this business.'),
        'website': tkdT('Website not available for this business.'),
        'directions': tkdT('Address not available for directions.'),
        'booking': tkdT('Online booking not available for this business.')
    };

    alert(messages[actionType] || tkdT('This action is not available.'));
}

// Delegated bindings replacing the former inline onclick attributes
// (wp.org enqueue compliance). The share anchors are plain links and
// navigate on their own — no JS involvement is needed for them.
document.addEventListener('click', function (e) {
    var el = e.target.closest ? e.target.closest('[data-tkd-unavailable]') : null;
    if (el) {
        e.preventDefault();
        handleUnavailableAction(el.getAttribute('data-tkd-unavailable'));
        return;
    }
    el = e.target.closest ? e.target.closest('[data-tkd-copy-url]') : null;
    if (el) {
        e.preventDefault();
        copyPageUrl(el.getAttribute('data-tkd-copy-url'));
    }
});
})();
