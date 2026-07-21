/* TURNKEYDIR Wizard Complete partial script. Externalized from admin/partials/wizard-complete.php for WordPress.org compliance. Behavior unchanged. */
/* Confetti celebration on load */
(function() {
    var wrapper = document.querySelector('.tkd-celebration-wrapper');
    if (!wrapper) return;
    var colors = ['#1A5BFA', '#00a32a', '#6B9FFF', '#dba617', '#ff6b6b'];
    for (var i = 0; i < 20; i++) {
        var dot = document.createElement('span');
        dot.className = 'tkd-confetti';
        dot.style.left = (40 + Math.random() * 20) + '%';
        dot.style.background = colors[Math.floor(Math.random() * colors.length)];
        dot.style.animationDelay = (Math.random() * 0.6) + 's';
        dot.style.transform = 'rotate(' + (Math.random() * 360) + 'deg)';
        wrapper.appendChild(dot);
    }
})();
