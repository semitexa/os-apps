/*
 * Apps, one app, the groups and one group stand each in a window of its own. A page drawn after a
 * change (data-apps-changed) says so, and the others draw themselves anew: a list its row, an app
 * the group that can hold it now. Not under somebody's hands: a page with something typed or chosen
 * and not sent stays as it is.
 */
(function () {
    'use strict';
    if (!('BroadcastChannel' in window)) return;
    var said = new BroadcastChannel('os-apps');
    if (document.querySelector('[data-apps-changed]')) {
        said.postMessage('changed');
        // Said once: drawn anew, this page has changed nothing.
        var address = new URL(window.location.href);
        address.searchParams.delete('changed');
        window.history.replaceState(window.history.state, '', address);
    }

    function touched(field) {
        if (field.type === 'checkbox' || field.type === 'radio') return field.checked !== field.defaultChecked;
        if (field.tagName !== 'SELECT') return field.type !== 'hidden' && field.value !== field.defaultValue;
        var chosen = Array.prototype.find.call(field.options, function (option) { return option.defaultSelected; }) || field.options[0];
        return chosen !== undefined && field.value !== chosen.value;
    }
    said.onmessage = function () {
        if (!Array.prototype.some.call(document.querySelectorAll('input, select, textarea'), touched)) window.location.reload();
    };
})();
