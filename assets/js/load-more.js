(function () {
    'use strict';
    document.querySelectorAll('.acclsc-load-more').forEach(function (list) {
        var button = list.querySelector('.acclsc-load-more__button');
        var items = list.querySelector('.acclsc-load-more__items');
        var status = list.querySelector('.acclsc-load-more__status');
        var seen = new Set(JSON.parse(list.dataset.ids));
        var page = 1;
        var loading = false;
        button.addEventListener('click', async function () {
            if (loading || button.hidden) { return; }
            loading = true;
            button.disabled = true;
            items.setAttribute('aria-busy', 'true');
            status.textContent = 'Loading more items…';
            try {
                var url = new URL(list.dataset.endpoint);
                url.searchParams.set('loop', list.dataset.loop);
                url.searchParams.set('page', String(page + 1));
                var response = await fetch(url, {credentials: 'same-origin', cache: 'no-store', headers: {'X-WP-Nonce': list.dataset.nonce}});
                if (!response.ok) { throw new Error('Request failed'); }
                var result = await response.json();
                if (!Array.isArray(result.ids) || result.page !== page + 1 || typeof result.html !== 'string' || typeof result.has_more !== 'boolean') { throw new Error('Invalid response'); }
                var template = document.createElement('template');
                template.innerHTML = result.html;
                var nodes = Array.from(template.content.children);
                if (nodes.length !== result.ids.length) { throw new Error('Invalid items'); }
                var appended = 0;
                nodes.forEach(function (node, index) {
                    if (!seen.has(result.ids[index])) {
                        items.appendChild(node);
                        seen.add(result.ids[index]);
                        appended++;
                    }
                });
                page = result.page;
                button.hidden = !result.has_more;
                status.textContent = appended + ' more items loaded.' + (result.has_more ? '' : ' All items are loaded.');
                // Leave a keyboard user at the new content when the final button disappears.
                if (button.hidden && document.activeElement === button && appended) {
                    var firstNew = nodes.find(function (node) { return node.isConnected; });
                    if (firstNew) { firstNew.setAttribute('tabindex', '-1'); firstNew.focus(); }
                }
            } catch (error) {
                status.textContent = 'Unable to load more items. Please try again.';
            } finally {
                loading = false;
                button.disabled = false;
                items.removeAttribute('aria-busy');
            }
        });
    });
}());
