/* TermConnect — Peer Sites screen: feed Poll Now buttons
 *
 * Data from PHP (includes/admin/peer-sites-admin.php): window.tconnPeerSitesPoll.
 */
(function() {
    document.querySelectorAll('.tconn-clear-peer-cache, .tconn-clear-feed-cache').forEach(function( btn ) {
        btn.addEventListener('click', function() {
            btn.disabled = true;
            var status = btn.nextElementSibling;
            var data   = new FormData();
            data.append('action', 'tconn_clear_peer_cache');
            data.append('nonce', btn.dataset.nonce);
            data.append('peer_site_slug', btn.dataset.peerSiteSlug);
            fetch(ajaxurl, { method: 'POST', body: data, credentials: 'same-origin' })
                .then(function( r ) { return r.json(); })
                .then(function( json ) {
                    btn.disabled = false;
                    if ( json.success ) {
                        if ( status ) { status.style.display = 'inline'; setTimeout(function() { status.style.display = 'none'; }, 4000); }
                        var cell = document.querySelector('.tconn-peer-site-status-cell[data-peer-site-slug="' + btn.dataset.peerSiteSlug + '"]');
                        if ( cell ) {
                            var cachedEl = cell.querySelector('.tconn-peer-stats-count');
                            if ( cachedEl ) { cachedEl.textContent = tconnPeerSitesPoll.zeroPostsCached; }
                            var postsEl = cell.querySelector('.tconn-feed-stat-posts small');
                            if ( postsEl ) { postsEl.textContent = '0 ' + tconnPeerSitesPoll.posts + ', 0 ' + tconnPeerSitesPoll.categories; }
                        }
                    }
                })
                .catch(function() { btn.disabled = false; });
        });
    });

    document.querySelectorAll('.tconn-poll-feed-now').forEach(function( btn ) {
        btn.addEventListener('click', function() {
            btn.disabled = true;
            btn.textContent = tconnPeerSitesPoll.polling;
            var data = new FormData();
            data.append('action', 'tconn_poll_feed_now');
            data.append('nonce', btn.dataset.nonce);
            data.append('peer_site_slug', btn.dataset.peerSiteSlug);
            fetch(ajaxurl, { method: 'POST', body: data, credentials: 'same-origin' })
                .then(function( r ) { return r.json(); })
                .then(function( json ) {
                    btn.disabled = false;
                    btn.textContent = tconnPeerSitesPoll.pollNow;
                    if ( json.success ) {
                        var cell = document.querySelector('.tconn-peer-site-status-cell[data-peer-site-slug="' + btn.dataset.peerSiteSlug + '"]');
                        if ( cell ) {
                            var postsEl = cell.querySelector('.tconn-feed-stat-posts small');
                            if ( postsEl ) { postsEl.textContent = json.data.post_count + ' ' + tconnPeerSitesPoll.posts + ', ' + json.data.cat_count + ' ' + tconnPeerSitesPoll.categories; }
                            var timeEl = cell.querySelector('.tconn-feed-stat-time');
                            if ( timeEl ) { timeEl.textContent = tconnPeerSitesPoll.lastPollPerformedJustNow; }
                        }
                    }
                })
                .catch(function() { btn.disabled = false; btn.textContent = tconnPeerSitesPoll.pollNow; });
        });
    });
})();
