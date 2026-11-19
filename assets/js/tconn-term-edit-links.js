/* TermConnect — Term edit screen: External Links field
 *
 * Data from PHP (includes/admin/term-edit.php): window.tconnTermEditLinks.
 */
(function(){
    var dd           = document.getElementById(tconnTermEditLinks.dropdownId);
    var addBtn       = dd ? document.querySelector('[data-dropdown="' + tconnTermEditLinks.dropdownId + '"]') : null;
    var ajaxUrl = typeof ajaxurl !== 'undefined' ? ajaxurl : '';
    // TermConnect-specific nonce for suggest AJAX (always available regardless of HyperTaxonomy).
    var tconnSuggestNonce = tconnTermEditLinks.suggestNonce;
    var tconnTaxonomy = tconnTermEditLinks.taxonomy;
    function getSuggestNonce() { return tconnSuggestNonce; }
    function getLocalTax()     {
        return tconnTaxonomy || ( typeof HTAX_Ajax !== 'undefined' ? ( HTAX_Ajax.taxonomy || '' ) : '' );
    }

    function hasVisibleRows() {
        if (!dd) return false;
        var rows = dd.querySelectorAll('.tconn-links-dd-row');
        for (var i = 0; i < rows.length; i++) {
            if (rows[i].style.display !== 'none') return true;
        }
        return false;
    }
    function syncAddBtn() {
        if (!addBtn) return;
        addBtn.style.display = hasVisibleRows() ? '' : 'none';
    }

    // Open/close the dropdown when the + button is clicked.
    // Uses a data attribute as open/closed state to avoid relying on
    // computed vs inline display (HyperTaxonomy's CSS sets display:none via stylesheet,
    // so dd.style.display starts empty even when visually hidden).
    if (addBtn && dd) {
        addBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            if (dd.dataset.tconnOpen === '1') {
                dd.style.display  = 'none';
                dd.dataset.tconnOpen = '';
                return;
            }
            var rect = addBtn.getBoundingClientRect();
            dd.style.position = 'fixed';
            dd.style.zIndex   = '99999';
            dd.style.top      = (rect.bottom + 4) + 'px';
            dd.style.left     = Math.max(4, rect.left) + 'px';
            dd.style.display  = 'block';
            dd.dataset.tconnOpen = '1';
        });

        // Close on outside click or Escape.
        document.addEventListener('click', function(e) {
            if (dd.dataset.tconnOpen !== '1') return;
            var sel = '.tconn-links-add-btn';
            if (e.target.closest && (e.target.closest('[data-dropdown="' + dd.id + '"]') || e.target.closest('#' + dd.id))) return;
            dd.style.display  = 'none';
            dd.dataset.tconnOpen = '';
        });
        document.addEventListener('keydown', function(e) {
            if ((e.key === 'Escape' || e.keyCode === 27) && dd.dataset.tconnOpen === '1') {
                dd.style.display  = 'none';
                dd.dataset.tconnOpen = '';
                addBtn.focus();
            }
        });
    }
    function escAttr(s) { return s.replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }
    function escHtml(s) { return s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }

    function resetRow(row) {
        var inputArea   = row.querySelector('.tconn-links-dd-input-area');
        var inp         = row.querySelector('.tconn-links-dd-input');
        var pre         = row.querySelector('.tconn-links-dd-preview');
        var selLabel    = row.querySelector('.tconn-feed-selected-label');
        var pickerPanel = row.querySelector('.tconn-feed-picker-panel');
        if (inputArea)   { inputArea.style.display = 'none'; }
        if (inp)         { inp.name = ''; inp.required = false; inp.disabled = true; inp.value = ''; inp.dataset.acSelected = '0'; inp.dataset.acLabel = ''; }
        if (pre)         { pre.textContent = ''; pre.style.display = 'none'; }
        if (selLabel)    { selLabel.textContent = ''; selLabel.style.display = 'none'; }
        if (pickerPanel) { pickerPanel.style.display = 'none'; }
        row.style.display = 'none';
    }

    function showTypeList() {
        var header    = dd ? dd.querySelector('.tconn-links-dd-header') : null;
        var container = dd ? dd.closest('td, .form-field').querySelector('.tconn-links-container') : null;
        if (header) header.style.display = 'none';
        if (!dd) return;
        dd.querySelectorAll('.tconn-links-dd-row').forEach(function(r) {
            // Delegated-only pills don't fill the slot — user can still add a local value.
            var hasPill = container && container.querySelector('.tconn-link-pill:not(.tconn-link-pill-delegated)[data-slug="' + r.dataset.slug + '"]');
            r.style.display = hasPill ? 'none' : '';
            var ia = r.querySelector('.tconn-links-dd-input-area');
            if (ia) ia.style.display = 'none';
        });
    }

    // Creates a pill in the container and hides the dropdown row.
    // displayLabel: human-readable label for feed categories (overrides stored id for display).
    function commitRow(row, displayLabel) {
        var slug     = row.dataset.slug;
        var label    = row.dataset.label;
        var prefix   = row.dataset.prefix || '';
        var platform = row.dataset.platform || 'other';
        var inp      = row.querySelector('.tconn-links-dd-input');
        var id       = inp ? inp.value.trim() : '';
        if (!id) return;
        // Block free-form text for link types that require autocomplete selection
        // (those whose suggestions are advisory, data-suggest-free="1", keep typed input).
        if (inp && inp.dataset.suggestAction && inp.dataset.suggestFree !== '1' && inp.dataset.acSelected !== '1') { return; }

        var shown     = displayLabel || id;
        var container = dd ? dd.closest('td, .form-field').querySelector('.tconn-links-container') : null;
        var btn       = addBtn;
        var url       = (platform !== 'feed' && prefix) ? prefix + id
                      : (platform === 'feed' && row.dataset.siteUrl) ? row.dataset.siteUrl
                      : '';

        var pill = document.createElement('span');
        pill.className        = 'tconn-link-pill tconn-link-pill-local';
        pill.dataset.slug     = slug;
        pill.dataset.label    = label;
        pill.dataset.platform = platform;
        pill.dataset.prefix   = prefix;

        if (url) {
            var a = document.createElement('a');
            a.href = url; a.target = '_blank'; a.rel = 'noopener noreferrer';
            a.style.cssText = 'color:inherit;text-decoration:none';
            a.title = url;
            a.textContent = label + ': ' + shown + ' ↗';
            pill.appendChild(a);
        } else {
            pill.appendChild(document.createTextNode(label + ': ' + shown + ' ↗'));
        }
        var rm = document.createElement('button');
        rm.type = 'button'; rm.className = 'tconn-link-pill-remove';
        rm.tabIndex = -1; rm.innerHTML = '&times;';
        rm.setAttribute('aria-label', 'Remove ' + label + ' link');
        pill.appendChild(rm);

        var hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = 'tconn_links[' + slug + ']';
        hidden.value = id;
        pill.appendChild(hidden);

        var acLabel = inp ? (inp.dataset.acLabel || '') : '';
        var hiddenLabel = document.createElement('input');
        hiddenLabel.type = 'hidden';
        hiddenLabel.name = 'tconn_link_labels[' + slug + ']';
        hiddenLabel.value = acLabel;
        pill.appendChild(hiddenLabel);

        var hiddenFetched = document.createElement('input');
        hiddenFetched.type = 'hidden';
        hiddenFetched.name = 'tconn_link_fetched[' + slug + ']';
        hiddenFetched.value = '0';
        pill.appendChild(hiddenFetched);

        // Remove any existing delegated-only pill for this slug before inserting the new local pill.
        if (container) {
            var prevDelegated = container.querySelector('.tconn-link-pill-delegated[data-slug="' + escAttr(slug) + '"]');
            if (prevDelegated) prevDelegated.remove();
        }

        if (btn) { container.insertBefore(pill, btn); }
        else     { container.appendChild(pill); }

        resetRow(row);
        showTypeList();
        syncAddBtn();
        // Close dropdown after adding one link.
        dd.style.display  = 'none';
        dd.dataset.tconnOpen = '';
    }

    // ---- Feed category picker ----
    function loadFeedCategories(peerSiteSlug, listEl, force) {
        listEl.innerHTML = '<em style="padding:4px 8px;display:block;color:#888">' + tconnTermEditLinks.loading + '</em>';
        var params = 'action=tconn_feed_categories&nonce=' + encodeURIComponent(getSuggestNonce())
            + '&peer_site_slug=' + encodeURIComponent(peerSiteSlug) + '&taxonomy=' + encodeURIComponent(getLocalTax()) + (force ? '&force=1' : '');
        fetch(ajaxUrl,{method:'POST',body:params,headers:{'Content-Type':'application/x-www-form-urlencoded'},credentials:'same-origin'})
            .then(function(r){return r.json();})
            .then(function(json){
                if (!json.success || !json.data.length) {
                    listEl.innerHTML = '<em style="padding:4px 8px;display:block;color:#888">' + tconnTermEditLinks.noCategories + '</em>';
                    return;
                }
                listEl.dataset.allCats = JSON.stringify(json.data);
                renderFeedCatList(listEl, json.data, '');
            })
            .catch(function(){
                listEl.innerHTML = '<em style="padding:4px 8px;display:block;color:#888">' + tconnTermEditLinks.categoriesFailed + '</em>';
            });
    }
    function renderFeedCatList(listEl, cats, filter) {
        var lf = filter.toLowerCase(), html = '';
        cats.forEach(function(cat){
            if (lf && cat.label.toLowerCase().indexOf(lf) === -1 && cat.slug.toLowerCase().indexOf(lf) === -1) { return; }
            var rid = 'tconn_fcat_' + Math.random().toString(36).slice(2);
            html += '<label style="display:flex;align-items:center;gap:6px;padding:3px 8px;cursor:pointer">'
                + '<input type="radio" name="tconn_feed_cat_pick" value="' + escAttr(cat.slug) + '" data-label="' + escAttr(cat.label) + '" id="' + rid + '">'
                + '<span>' + escHtml(cat.label) + '</span></label>';
        });
        listEl.innerHTML = html || '<em style="padding:4px 8px;display:block;color:#888">' + tconnTermEditLinks.noMatches + '</em>';
    }

    if (dd) {
        // Click on a type row label: show its input, hide all other rows.
        dd.addEventListener('click', function(e) {
            // Back button: restore type list.
            if (e.target.closest('.tconn-links-dd-back-btn')) {
                showTypeList();
                syncAddBtn();
                return;
            }
            var typeLabel = e.target.closest('.tconn-links-dd-typerow-label');
            if (!typeLabel) return;
            var row      = typeLabel.closest('.tconn-links-dd-row');
            if (!row) return;
            var platform  = row.dataset.platform || 'other';
            var slug      = row.dataset.slug;
            var inp       = row.querySelector('.tconn-links-dd-input');
            var inputArea = row.querySelector('.tconn-links-dd-input-area');
            var prev      = inputArea ? inputArea.querySelector('.tconn-links-dd-preview') : null;

            // Hide all other rows and show back header.
            dd.querySelectorAll('.tconn-links-dd-row').forEach(function(r) {
                if (r !== row) r.style.display = 'none';
            });
            var header = dd.querySelector('.tconn-links-dd-header');
            if (header) header.style.display = '';

            if (inputArea) inputArea.style.display = '';

            if (platform !== 'feed') {
                if (inp) {
                    inp.name = 'tconn_links[' + slug + ']';
                    inp.required = true; inp.disabled = false; inp.focus();
                    var action = inp.dataset.suggestAction;
                    if (action && !inp.dataset.acWired && typeof jQuery !== 'undefined') {
                        inp.dataset.acWired = '1';
                        (function(theInp, theRow, theSlug, thePrev){
                            jQuery(theInp).autocomplete({
                                source: function(req, resp) {
                                    var p = 'action=' + encodeURIComponent(action)
                                        + '&nonce=' + encodeURIComponent(getSuggestNonce())
                                        + '&peer_site_slug=' + encodeURIComponent(theInp.dataset.peerSiteSlug || theSlug)
                                        + '&taxonomy=' + encodeURIComponent(getLocalTax())
                                        + '&q=' + encodeURIComponent(req.term);
                                    fetch(ajaxUrl,{method:'POST',body:p,headers:{'Content-Type':'application/x-www-form-urlencoded'},credentials:'same-origin'})
                                        .then(function(r){return r.json();})
                                        .then(function(j){resp(j.success ? j.data : []);})
                                        .catch(function(){resp([]);});
                                },
                                minLength: 2,
                                select: function(ev, ui) {
                                    theInp.value = ui.item.value;
                                    theInp.dataset.acSelected = '1';
                                    theInp.dataset.acLabel = ui.item.label || '';
                                    if (thePrev) {
                                        var pfx = theRow.dataset.prefix || '';
                                        thePrev.textContent   = (pfx && ui.item.value) ? pfx + ui.item.value : '';
                                        thePrev.style.display = thePrev.textContent ? '' : 'none';
                                    }
                                }
                            });
                        })(inp, row, slug, prev);
                    }
                }
            }
        });

        // Radio selected in feed picker: encode identifier and commit as pill.
        dd.addEventListener('change', function(e) {
            if (!e.target.name || e.target.name !== 'tconn_feed_cat_pick') return;
            var row         = e.target.closest('.tconn-links-dd-row');
            var inp         = row.querySelector('.tconn-links-dd-input');
            var selLabel    = row.querySelector('.tconn-feed-selected-label');
            var pickerPanel = row.querySelector('.tconn-feed-picker-panel');
            var pickedSlug  = e.target.value;
            var pickedLabel = e.target.dataset.label || pickedSlug;
            var stored = (pickedSlug === pickedLabel) ? pickedSlug : JSON.stringify({s: pickedSlug, l: pickedLabel});
            if (inp) { inp.value = stored; }
            if (selLabel)    { selLabel.textContent = pickedLabel; selLabel.style.display = ''; }
            if (pickerPanel) { pickerPanel.style.display = 'none'; }
            commitRow(row, pickedLabel);
        });

        // Text input: update URI preview and clear autocomplete-selected marker.
        dd.addEventListener('input', function(e) {
            if (!e.target.classList.contains('tconn-links-dd-input')) return;
            e.target.dataset.acSelected = '';
            e.target.dataset.acLabel = '';
            var row  = e.target.closest('.tconn-links-dd-row');
            var prev = row.querySelector('.tconn-links-dd-preview');
            if (!prev) return;
            var prefix = row.dataset.prefix || '';
            prev.textContent   = (e.target.value && prefix) ? prefix + e.target.value : '';
            prev.style.display = prev.textContent ? '' : 'none';
        });

        // Feed filter: re-render category list.
        dd.addEventListener('input', function(e) {
            if (!e.target.classList.contains('tconn-feed-filter')) return;
            var panel  = e.target.closest('.tconn-feed-picker-panel');
            var listEl = panel ? panel.querySelector('.tconn-feed-category-list') : null;
            if (!listEl || !listEl.dataset.allCats) return;
            renderFeedCatList(listEl, JSON.parse(listEl.dataset.allCats), e.target.value);
        });

        // Enter key in text input: commit immediately.
        dd.addEventListener('keydown', function(e) {
            if (e.key !== 'Enter') return;
            if (!e.target.classList.contains('tconn-links-dd-input')) return;
            var row = e.target.closest('.tconn-links-dd-row');
            if (!row || row.dataset.platform === 'feed') return;
            e.preventDefault();
            if (e.target.value.trim()) { commitRow(row); }
        });

        // "Pick category" button toggles the picker panel.
        dd.addEventListener('click', function(e) {
            var pickBtn = e.target.closest('.tconn-feed-pick-btn');
            if (!pickBtn) return;
            var row         = pickBtn.closest('.tconn-links-dd-row');
            var pickerPanel = row.querySelector('.tconn-feed-picker-panel');
            var listEl      = row.querySelector('.tconn-feed-category-list');
            var peerSiteSlug      = pickBtn.dataset.peerSiteSlug;
            if (pickerPanel.style.display === 'none') {
                pickerPanel.style.display = '';
                if (listEl && !listEl.dataset.loaded) { listEl.dataset.loaded = '1'; loadFeedCategories(peerSiteSlug, listEl, false); }
            } else {
                pickerPanel.style.display = 'none';
            }
        });

        // "Refresh from feed" button.
        dd.addEventListener('click', function(e) {
            var refreshBtn = e.target.closest('.tconn-feed-refresh');
            if (!refreshBtn) return;
            var row    = refreshBtn.closest('.tconn-links-dd-row');
            var listEl = row.querySelector('.tconn-feed-category-list');
            var peerSiteSlug = refreshBtn.dataset.peerSiteSlug;
            if (listEl) { delete listEl.dataset.loaded; loadFeedCategories(peerSiteSlug, listEl, true); }
        });

        // When dropdown closes: commit an active free-text row; discard suggest rows.
        new MutationObserver(function(muts) {
            muts.forEach(function(m) {
                var closing = m.attributeName === 'style' && dd.dataset.tconnOpen !== '1';
                if (!closing) return;
                dd.querySelectorAll('.tconn-links-dd-row').forEach(function(row) {
                    if (row.dataset.platform === 'feed') return;
                    var inputArea = row.querySelector('.tconn-links-dd-input-area');
                    var inp       = row.querySelector('.tconn-links-dd-input');
                    if (!inputArea || inputArea.style.display === 'none') return;
                    if (!inp || !inp.value.trim()) { resetRow(row); showTypeList(); syncAddBtn(); return; }
                    if (inp.dataset.suggestAction && inp.dataset.suggestFree !== '1' && inp.dataset.acSelected !== '1') {
                        resetRow(row); showTypeList(); syncAddBtn(); return;
                    }
                    commitRow(row);
                });
            });
        }).observe(dd, {attributes: true, attributeFilter: ['style']});
    }

    // x on existing pill: clear hidden inputs, hide pill (or transform to delegated if a delegated match exists).
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('.tconn-link-pill-remove');
        if (!btn) return;
        var pill = btn.closest('.tconn-link-pill');
        if (!pill) return;
        var slug = pill.dataset.slug;

        // If the local value has a matching delegated link, keep the pill visible but switch it to delegated style.
        if (pill.dataset.hasDelegated) {
            pill.querySelectorAll('input[type=hidden]').forEach(function(inp) { inp.value = ''; });
            pill.classList.remove('tconn-link-pill-local', 'tconn-link-pill-suppressed');
            pill.classList.add('tconn-link-pill-delegated');
            delete pill.dataset.hasDelegated;
            btn.remove();
            showTypeList();
            syncAddBtn();
            return;
        }

        pill.querySelectorAll('input[type=hidden]').forEach(function(inp) { inp.value = ''; });
        pill.style.display = 'none';
        if (dd) {
            var row = dd.querySelector('.tconn-links-dd-row[data-slug="' + slug + '"]');
            if (row) { resetRow(row); row.style.display = ''; }
        }
        syncAddBtn();
    });

    // Pre-fill from tconn_lt / tconn_value URL params (Accept link from suggestions queue).
    (function(){
        var params  = new URLSearchParams(window.location.search);
        var peerSiteSlug  = params.get('tconn_lt');
        var tconnValue = params.get('tconn_value');
        if (!peerSiteSlug || !tconnValue || !dd) return;
        var row = dd.querySelector('.tconn-links-dd-row[data-slug="' + peerSiteSlug + '"]');
        if (!row) return;
        var inp = row.querySelector('.tconn-links-dd-input');
        if (!inp) return;
        // Show the row and open its input area.
        row.style.display = '';
        var area = row.querySelector('.tconn-links-dd-input-area');
        if (area) area.style.display = '';
        inp.value = tconnValue;
        // Mark as accepted so commitRow does not block on autocomplete guard.
        inp.dataset.acSelected = '1';
        commitRow(row);
        // Clean the params from the URL without a page reload.
        var clean = new URL(window.location.href);
        clean.searchParams.delete('tconn_lt');
        clean.searchParams.delete('tconn_value');
        history.replaceState(null, '', clean.toString());
    })();
})();
