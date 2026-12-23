
(function () {
    function note(text) {
        var t = document.getElementById('demo-note');
        if (!t) {
            t = document.createElement('div');
            t.id = 'demo-note';
            t.setAttribute('role', 'status');
            document.body.appendChild(t);
        }
        t.textContent = text || 'Not available in this demo: nothing is saved or sent.';
        t.className = 'on';
        clearTimeout(t.timer);
        t.timer = setTimeout(function () { t.className = ''; }, 3500);
    }
    var realFetch = window.fetch;
    window.fetch = function (url, options) {
        if (String(url).indexOf('assets/') !== -1) { return realFetch.call(window, url, options); }
        if (options && options.method === 'POST') { note(); }
        return new Promise(function () {});
    };
    window.EventSource = undefined;
    if (navigator.serviceWorker) { navigator.serviceWorker.register = function () { return new Promise(function () {}); }; }
    HTMLFormElement.prototype.submit = HTMLFormElement.prototype.requestSubmit = function () { note(); };
    window.addEventListener('submit', function (e) { e.preventDefault(); e.stopImmediatePropagation(); note(); }, true);
    window.addEventListener('click', function (e) {
        var off = e.target.closest && e.target.closest('[data-demo-off]');
        if (off) { e.preventDefault(); e.stopImmediatePropagation(); note('That page is not part of this demo.'); }
    }, true);
})();
