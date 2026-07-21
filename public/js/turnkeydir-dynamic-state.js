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
// State Page Functionality - Matching City Template
document.addEventListener('DOMContentLoaded', function() {
    // Animate statistics on scroll
    if ('IntersectionObserver' in window) {
        const statsObserver = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    animateStatNumbers(entry.target);
                    statsObserver.unobserve(entry.target);
                }
            });
        });
        
        document.querySelectorAll('.tkd-stat-number').forEach(stat => {
            statsObserver.observe(stat);
        });
    }
    
});

/**
 * Copy page URL to clipboard with notification
 * NOTE: Similar function exists in dynamic-city.php and dynamic-country.php
 * Future consolidation candidate - see Phase 11 review
 */
function copyPageUrl(url) {
    if (navigator.clipboard) {
        navigator.clipboard.writeText(url).then(() => {
            showNotification('Page URL copied to clipboard!', 'success');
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
        showNotification('Page URL copied to clipboard!', 'success');
    } catch (err) {
        showNotification('Failed to copy URL. Please copy manually: ' + url, 'error');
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

/**
 * Animate stat numbers with counting effect
 * NOTE: Similar function exists in dynamic-city.php and dynamic-country.php
 * This version is simplified without percentage handling
 * Future consolidation candidate - see Phase 11 review
 */
function animateStatNumbers(element) {
    const text = element.textContent.trim();
    
    // Skip animation for non-numeric content
    if (text.includes('<') || text.includes('%') || isNaN(parseFloat(text.replace(/,/g, '')))) {
        return;
    }
    
    const finalValue = parseFloat(text.replace(/,/g, ''));
    const duration = 1500;
    const increment = finalValue / (duration / 16);
    let currentValue = 0;
    
    const timer = setInterval(() => {
        currentValue += increment;
        if (currentValue >= finalValue) {
            currentValue = finalValue;
            clearInterval(timer);
        }
        
        if (finalValue % 1 === 0) {
            element.textContent = Math.floor(currentValue).toLocaleString();
        } else {
            element.textContent = currentValue.toFixed(1);
        }
    }, 16);
}

// Handle unavailable actions (for disabled buttons)
function handleUnavailableAction(actionType) {
    const messages = {
        'phone': 'Phone number not available for this business.',
        'website': 'Website not available for this business.',
        'directions': 'Address not available for directions.',
        'booking': 'Online booking not available for this business.'
    };

    alert(messages[actionType] || 'This action is not available.');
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
