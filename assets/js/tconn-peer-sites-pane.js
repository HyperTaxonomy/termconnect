/* TermConnect — Peer Sites screen: add/edit pane
 *
 * Data from PHP (includes/admin/peer-sites-admin.php): window.tconnPeerSitesPane.
 */
(function() {
    var radios      = document.querySelectorAll('[name="tconn_lt_platform"]');
    var rowWP       = document.getElementById('tconn-lt-pane-remote-tax-row');
    var rowPoll     = document.getElementById('tconn-lt-pane-poll-row');
    var rowMaxPosts = document.getElementById('tconn-lt-pane-maxposts-row');
    var uriInput    = document.getElementById('tconn-lt-pane-uri');
    var uriLabel    = document.getElementById('tconn-lt-pane-uri-label');
    var uriDesc     = document.getElementById('tconn-lt-pane-uri-desc');
    var labelDesc   = document.getElementById('tconn-lt-pane-label-desc');
    var uriLabels = {
        wordpress: tconnPeerSitesPane.peerSiteUrl + ' <span class="required">*</span>',
        feed:      tconnPeerSitesPane.feedUrl + ' <span class="required">*</span>',
        mediawiki: tconnPeerSitesPane.wikiUrl + ' <span class="required">*</span>',
        other:     tconnPeerSitesPane.uriPrefix + ' <span class="required">*</span>'
    };
    var uriPlaceholders = {
        wordpress: 'https://example.com',
        feed:      'https://example.com/feed/',
        mediawiki: 'https://wiki.example.com/wiki/',
        other:     'https://example.com/concepts/'
    };
    var uriDescs = {
        wordpress: tconnPeerSitesPane.uriDescWordpress,
        feed:      tconnPeerSitesPane.uriDescFeed,
        mediawiki: tconnPeerSitesPane.uriDescMediawiki,
        other:     tconnPeerSitesPane.uriDescOther
    };

    function updatePlatform() {
        var sel    = document.querySelector('[name="tconn_lt_platform"]:checked');
        var val    = sel ? sel.value : 'other';
        var isFeed = ( val === 'feed' );
        if ( rowWP ) { rowWP.style.display = ( val === 'wordpress' ) ? '' : 'none'; }
        if ( rowPoll ) {
            rowPoll.style.display = isFeed ? '' : 'none';
            rowPoll.querySelectorAll('input').forEach(function( inp ) { inp.disabled = ! isFeed; });
        }
        if ( rowMaxPosts ) {
            rowMaxPosts.style.display = isFeed ? '' : 'none';
            rowMaxPosts.querySelectorAll('input').forEach(function( inp ) { inp.disabled = ! isFeed; });
        }
        if ( uriLabel ) { uriLabel.innerHTML  = uriLabels[ val ] || uriLabels.other; }
        if ( uriInput ) { uriInput.placeholder = uriPlaceholders[ val ] || uriPlaceholders.other; }
        if ( uriDesc )  { uriDesc.textContent  = uriDescs[ val ] || uriDescs.other; }
    }
    radios.forEach(function( r ) { r.addEventListener('change', updatePlatform); });
    updatePlatform();

    // ---- Pane open / close ----
    var backdrop   = document.getElementById('tconn-lt-pane-backdrop');
    var pane       = document.getElementById('tconn-lt-pane');
    var addBtn     = document.getElementById('tconn-lt-add-btn');
    var cancelBtn  = document.getElementById('tconn-lt-pane-cancel');
    var paneIsEdit = false;

    function openPane() {
        if ( backdrop ) { backdrop.style.display = ''; }
        if ( pane )     { pane.style.display     = ''; }
        paneSubmitting = false;
        paneBaseline   = paneState();
    }

    // Warn before leaving the page while the pane is open with unsaved changes: its values
    // are compared with those it opened with. Submitting the pane's form turns it off.
    var paneBaseline   = null;
    var paneSubmitting = false;
    function paneState() {
        var form = document.getElementById('tconn-lt-pane-form');
        return form ? new URLSearchParams( new FormData( form ) ).toString() : '';
    }
    window.addEventListener('beforeunload', function( e ) {
        if ( paneSubmitting || null === paneBaseline || ! pane || 'none' === pane.style.display ) { return; }
        if ( paneState() === paneBaseline ) { return; }
        // Browsers show their own wording; the value only has to be non-empty.
        e.preventDefault();
        e.returnValue = true;
    });
    function closePane() {
        if ( backdrop ) { backdrop.style.display = 'none'; }
        if ( pane )     { pane.style.display     = 'none'; }
    }

    // Built-in link types: only the taxonomy restriction and "show on
    // archives" are editable. Hide and disable the immutable fields (label,
    // URI, description, platform) so they neither show nor block submit.
    function setBuiltInMode( builtIn ) {
        [ 'tconn-lt-pane-label', 'tconn-lt-pane-uri', 'tconn-lt-pane-description' ].forEach( function( id ) {
            var el = document.getElementById( id );
            if ( ! el ) { return; }
            el.disabled = builtIn;
            var tr = el.closest('tr');
            if ( tr ) { tr.style.display = builtIn ? 'none' : ''; }
        } );
        var pwp = document.getElementById('tconn-lt-pane-platform-wp');
        if ( pwp ) { var ptr = pwp.closest('tr'); if ( ptr ) { ptr.style.display = builtIn ? 'none' : ''; } }
        radios.forEach( function( r ) { r.disabled = builtIn; } );
    }

    function openPaneAdd() {
        paneIsEdit = false;
        document.getElementById('tconn-lt-pane-nonce').value    = tconnLtPaneNonces.add;
        document.getElementById('tconn-lt-pane-action').value   = 'add';
        document.getElementById('tconn-lt-pane-slug-val').value = '';
        document.getElementById('tconn-lt-pane-slug-row').style.display = 'none';
        document.getElementById('tconn-lt-pane-label').value       = '';
        document.getElementById('tconn-lt-pane-uri').value         = '';
        document.getElementById('tconn-lt-pane-description').value = '';
        var remTax = document.getElementById('tconn-lt-pane-remote-tax');
        if ( remTax ) { remTax.value = ''; }
        var pollEl = document.getElementById('tconn-lt-pane-poll-interval');
        if ( pollEl ) { pollEl.value = '3600'; }
        var maxEl = document.getElementById('tconn-lt-pane-max-posts');
        if ( maxEl ) { maxEl.value = '500'; }
        document.getElementById('tconn-lt-pane-show-on-archives').checked = true;
        document.getElementById('tconn-lt-pane-platform-wp').checked = true;
        updatePlatform();
        setBuiltInMode( false );
        document.querySelectorAll('#tconn-lt-pane-taxonomies input[type="checkbox"]').forEach(function( cb ) { cb.checked = false; });
        if ( labelDesc ) { labelDesc.style.display = ''; }
        document.getElementById('tconn-lt-pane-title').textContent  = tconnPeerSitesPane.addPeerSite;
        document.getElementById('tconn-lt-pane-submit').textContent = tconnPeerSitesPane.addPeerSite;
        openPane();
        if ( uriInput ) { uriInput.focus(); }
    }

    function openPaneEdit( d ) {
        paneIsEdit = true;
        document.getElementById('tconn-lt-pane-nonce').value    = tconnLtPaneNonces.edit;
        document.getElementById('tconn-lt-pane-action').value   = 'edit';
        document.getElementById('tconn-lt-pane-slug-val').value = d.slug;
        document.getElementById('tconn-lt-pane-slug-row').style.display = '';
        document.getElementById('tconn-lt-pane-slug-display').textContent = d.slug;
        document.getElementById('tconn-lt-pane-label').value       = d.label || '';
        document.getElementById('tconn-lt-pane-uri').value         = d.uri_prefix || '';
        document.getElementById('tconn-lt-pane-description').value = d.description || '';
        var remTax = document.getElementById('tconn-lt-pane-remote-tax');
        if ( remTax ) { remTax.value = d.remote_taxonomy || ''; }
        var pollEl = document.getElementById('tconn-lt-pane-poll-interval');
        if ( pollEl ) { pollEl.value = d.poll_interval || 3600; }
        var maxEl = document.getElementById('tconn-lt-pane-max-posts');
        if ( maxEl ) { maxEl.value = d.max_cached_posts || 500; }
        document.getElementById('tconn-lt-pane-show-on-archives').checked = !! d.show_on_archives;
        radios.forEach(function( r ) { r.checked = ( r.value === d.platform ); });
        updatePlatform();
        document.querySelectorAll('#tconn-lt-pane-taxonomies input[type="checkbox"]').forEach(function( cb ) {
            cb.checked = ( d.taxonomies && d.taxonomies.indexOf( cb.value ) !== -1 );
        });
        if ( labelDesc ) { labelDesc.style.display = 'none'; }
        var builtIn = !! d.built_in;
        setBuiltInMode( builtIn );
        document.getElementById('tconn-lt-pane-title').textContent  = builtIn
            ? tconnPeerSitesPane.restrictToTaxonomies
            : tconnPeerSitesPane.editPeerSiteSettings;
        document.getElementById('tconn-lt-pane-submit').textContent = tconnPeerSitesPane.saveChanges;
        openPane();
        if ( builtIn ) {
            var firstTax = document.querySelector('#tconn-lt-pane-taxonomies input[type="checkbox"]');
            if ( firstTax ) { firstTax.focus(); }
        } else {
            document.getElementById('tconn-lt-pane-label').focus();
        }
    }

    if ( addBtn )   { addBtn.addEventListener('click',    openPaneAdd); }
    if ( cancelBtn ){ cancelBtn.addEventListener('click', closePane); }
    if ( backdrop ) { backdrop.addEventListener('click',  closePane); }
    document.addEventListener('keydown', function( e ) {
        if ( ( e.key === 'Escape' || e.keyCode === 27 ) && pane && pane.style.display !== 'none' ) { closePane(); }
    });
    document.addEventListener('click', function( e ) {
        var btn = e.target.closest('.tconn-lt-edit-btn');
        if ( ! btn ) { return; }
        try { openPaneEdit( JSON.parse( btn.dataset.type ) ); } catch ( ex ) {}
    });

    // Pre-fill URI prefix from tconn_suggest_url param and open the add pane.
    (function() {
        var params  = new URLSearchParams( window.location.search );
        var suggest = params.get('tconn_suggest_url');
        if ( ! suggest || ! uriInput ) { return; }
        openPaneAdd();
        uriInput.value = suggest;
        uriInput.focus();
        var clean = new URL( window.location.href );
        clean.searchParams.delete('tconn_suggest_url');
        history.replaceState( null, '', clean.toString() );
    })();

    // Ineligible links AJAX check (edit mode only).
    var paneForm  = document.getElementById('tconn-lt-pane-form');
    var confirmed = false;
    if ( paneForm ) {
        paneForm.addEventListener('submit', function( e ) {
            paneSubmitting = true;
            if ( confirmed || ! paneIsEdit ) { confirmed = false; return; }

            var slugEl = document.getElementById('tconn-lt-pane-slug-val');
            if ( ! slugEl || ! slugEl.value ) { return; }

            var taxes = Array.from(
                paneForm.querySelectorAll('[name="tconn_lt_taxonomies[]"]:checked')
            ).map(function( el ) { return el.value; });

            if ( taxes.length === 0 ) { return; }

            e.preventDefault();
            var submitBtn = document.getElementById('tconn-lt-pane-submit');
            if ( submitBtn ) { submitBtn.disabled = true; }

            var data = new FormData();
            data.append('action', 'tconn_peer_site_count_ineligible');
            data.append('nonce', tconnLtPaneNonces.edit);
            data.append('tconn_peer_site_slug', slugEl.value);
            taxes.forEach(function( t ) { data.append('tconn_lt_taxonomies[]', t); });

            fetch( ajaxurl, { method: 'POST', body: data, credentials: 'same-origin' })
                .then(function( r ) { return r.json(); })
                .then(function( json ) {
                    if ( json.success && json.data.count > 0 ) {
                        var msg = json.data.message;
                        if ( ! window.confirm( msg ) ) {
                            if ( submitBtn ) { submitBtn.disabled = false; }
                            return;
                        }
                    }
                    confirmed = true;
                    paneForm.submit();
                })
                .catch(function() {
                    confirmed = true;
                    if ( submitBtn ) { submitBtn.disabled = false; }
                    paneForm.submit();
                });
        });
    }
})();
