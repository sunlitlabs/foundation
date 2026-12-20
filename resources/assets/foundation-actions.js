// What inline onsubmit/onchange/onfocus attributes would do: a strict CSP blocks those, even with a nonce.
(function () {
    if (window.FoundationActions) return;
    window.FoundationActions = true;

    // Capture, so a cancelled submit is already cancelled when other listeners (the unsaved guard) see it.
    document.addEventListener('submit', function (e) {
        var message = e.target.getAttribute('data-foundation-confirm');
        if (message !== null && ! window.confirm(message)) e.preventDefault();
    }, true);

    document.addEventListener('change', function (e) {
        if (e.target.hasAttribute('data-foundation-submit-on-change') && e.target.form) e.target.form.submit();
    });

    document.addEventListener('focusin', function (e) {
        if (e.target.hasAttribute('data-foundation-select-on-focus')) e.target.select();
    });
})();
