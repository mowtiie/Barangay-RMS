(function () {
    var buttons = document.querySelectorAll('.role button');

    function open(button) {
        buttons.forEach(function (b) {
            var chosen = b === button;
            b.setAttribute('aria-expanded', chosen);
            document.getElementById(b.getAttribute('aria-controls')).classList.toggle('open', chosen);
        });
    }

    buttons.forEach(function (b) {
        b.addEventListener('click', function () {
            open(b);
            document.getElementById(b.getAttribute('aria-controls')).classList.add('changed');
            // Closing the role above can push the tapped one off a phone screen.
            if (b.getBoundingClientRect().top < 0) { b.scrollIntoView(); }
            history.replaceState(null, '', '#' + b.dataset.role);
        });
    });
    open(document.querySelector('.role button[data-role="' + location.hash.slice(1) + '"]') || buttons[0]);
})();
