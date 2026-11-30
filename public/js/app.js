// Small helpers shared by the back office. No build step, no framework.
window.toast = function (msg) {
    var t = document.getElementById('toast');
    if (!t) return;
    t.textContent = msg; t.style.display = 'block';
    setTimeout(function () { t.style.display = 'none'; }, 2600);
};
window.csrf = function () {
    var m = document.querySelector('meta[name=csrf-token]');
    return m ? m.content : '';
};
window.postJson = function (url, data) {
    return fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.csrf(), 'Accept': 'application/json' },
        body: JSON.stringify(data || {}),
        credentials: 'same-origin'
    }).then(function (r) { return r.json().then(function (j) { j._ok = r.ok; return j; }); });
};
// Confirm before dangerous forms: <form data-confirm="Delete this?">
document.addEventListener('submit', function (e) {
    var m = e.target.getAttribute('data-confirm');
    if (m && !window.confirm(m)) e.preventDefault();
});
// Register the service worker so the staff app can be installed and receive alerts.
if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js').catch(function () {});
}
