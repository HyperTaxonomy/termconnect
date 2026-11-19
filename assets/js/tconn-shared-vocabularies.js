/* TermConnect — Shared Vocabularies screen
 *
 * Data from PHP (includes/admin/shared-vocabularies.php): window.tconnSharedVocab.
 */
jQuery(function($){
    var nonce = tconnSharedVocab.nonce;
    var existingSources = tconnSharedVocab.sources;
    var tconnPeerSites     = tconnSharedVocab.peerSites;
    var tconnSvI18n           = {
        coverageWarning:          tconnSharedVocab.thisTermIsAlreadyCovered,
        coverageWarningSameScope: tconnSharedVocab.thisTermIsAlreadyIn,
        scopeLabels: tconnSharedVocab.scopeLabels,
    };
    var tconnSvEditOriginalRoots = null;
    var $form = $('#tconn-sv-form');
    var hierarchicalTaxonomies = tconnSharedVocab.hierarchicalTaxonomies;
    var formDirty = false;

    // Track any user edits inside the form.
    $form.on('change input', 'input, select, textarea', function(){
        formDirty = true;
    });

    // ---- TABS ----
    function activateTab(scope) {
        var $tab = $('#tconn-sv-tabs a[data-scope="' + scope + '"]');
        if (!$tab.length) return;
        $('#tconn-sv-tabs .nav-tab').removeClass('nav-tab-active');
        $tab.addClass('nav-tab-active');
        $('.tconn-sv-panel').hide();
        $('#tconn-sv-panel-' + scope).show();
    }
    function activeTabScope() {
        return $('#tconn-sv-tabs .nav-tab-active').data('scope') || '';
    }
    function reloadToCurrentTab() {
        var params = new URLSearchParams(window.location.search);
        params.set('scope', activeTabScope());
        location.href = location.pathname + '?' + params.toString();
    }

    $('#tconn-sv-tabs').on('click', 'a.nav-tab', function(e){
        e.preventDefault();
        var scope = $(this).data('scope');
        activateTab(scope);
        var params = new URLSearchParams(window.location.search);
        params.set('scope', scope);
        history.replaceState(null, '', location.pathname + '?' + params.toString());
    });

    // Activate tab from URL param (e.g. from term edit "Manage in Shared Vocabularies" link).
    (function(){
        var params = new URLSearchParams(window.location.search);
        var tab    = params.get('scope');
        if (tab) { activateTab(tab); }
    })();

    // ---- DRAG-DROP REORDER (per tab) ----
    tconnSharedVocab.tabScopes.forEach(function(sortableScope){
        var $tbody = $('#tconn-sv-tbody-' + sortableScope);
        if (!$tbody.length) return;
        $tbody.sortable({
            handle: '.tconn-sv-drag-handle',
            placeholder: 'tconn-sv-drag-placeholder',
            forcePlaceholderSize: true,
            helper: function(e, ui) {
                ui.children().each(function(){ $(this).width($(this).width()); });
                return ui;
            },
            stop: function(){
                var ids = [];
                $tbody.find('tr').each(function(){ ids.push($(this).data('id')); });
                $.post(ajaxurl, { action:'tconn_sv_reorder', nonce:nonce, scope:sortableScope, ids:ids });
            }
        });
    });

    // ---- FORM CONFIG PER SCOPE ----
    function configureFormForScope(scope, skipTaxLoad) {
        $('#tconn-sv-active-scope').val(scope);
        var isGroup       = (scope === 'local_group');
        var isRemoteGroup = (scope === 'remote_group');
        var isRoots       = (scope === 'roots');
        var isTerms       = (scope === 'terms');
        var isFull        = (scope === 'full');
        var taxHidden     = isGroup || isRemoteGroup;
        $('#tconn-sv-row-taxonomy').toggle(!taxHidden);
        $('#tconn-sv-row-roots').toggle(isRoots || isTerms);
        $('#tconn-sv-row-group').toggle(isGroup);
        $('#tconn-sv-row-remote-group').toggle(isRemoteGroup);
        $('#tconn-sv-row-misplace').toggle(isFull || isRoots || isRemoteGroup);
        $('#tconn-sv-row-rel-delegation').toggle(isFull);
        if (!isFull) {
            $('#tconn-sv-rel-delegation').prop('checked', false);
            $('#tconn-sv-cross-taxonomy').prop('checked', false);
            $('#tconn-sv-cross-taxonomy-row').hide();
        }
        $('#tconn-sv-roots-label').text(isTerms
            ? tconnSharedVocab.individualTerms
            : tconnSharedVocab.rootTerms);
        // Load groups hierarchy when local group scope selected.
        if (isGroup) { loadLocalGroups(); }
        // Reload taxonomy/group dropdowns when scope changes and peer already selected (unless caller handles it).
        if (!skipTaxLoad) {
            var peerSiteSlug = $('#tconn-sv-peer').val();
            if (!taxHidden && peerSiteSlug) {
                loadTaxonomiesForPeer(peerSiteSlug, isRoots);
            }
            if (isRemoteGroup && peerSiteSlug) {
                loadRemoteGroupsForPeer(peerSiteSlug);
            }
        }
    }

    $(document).on('change', '#tconn-sv-rel-delegation', function(){
        $('#tconn-sv-cross-taxonomy-row').toggle($(this).is(':checked'));
        if (!$(this).is(':checked')) { $('#tconn-sv-cross-taxonomy').prop('checked', false); }
    });

    function openForm(scope) {
        $('#tconn-sv-form-title').text(tconnSharedVocab.addVocabularySource);
        $('#tconn-sv-edit-id').val('');
        $('#tconn-sv-peer').val('');
        $form.find('input[type=text]').val('');
        $('#tconn-sv-description').val('');
        $form.find('input[name=tconn-sv-misplace][value=flag]').prop('checked', true);
        $form.find('input[name=tconn-sv-orphan-action][value=flag]').prop('checked', true);
        $('#tconn-sv-interval').val('daily');
        $('#tconn-sv-sync-name').prop('checked', true);
        $('#tconn-sv-sync-description').prop('checked', true);
        $('#tconn-sv-sync-links-label').hide();
        $('#tconn-sv-roots-list .tconn-link-pill').remove();
        $('#tconn-sv-coverage-warning').hide();
        $('#tconn-sv-term-search').val('').prop('disabled', true);
        $('#tconn-sv-remote-group').val('').prop('disabled', true).data('loaded-for', '');
        $('#tconn-sv-term-suggestions').hide().empty();
        $('#tconn-sv-taxonomy').empty()
            .append($('<option>').val('').text(tconnSharedVocab.selectPeerSiteFirst))
            .prop('disabled', true).data('loaded-for', '');
        $('#tconn-sv-conflict-area').hide();
        configureFormForScope(scope);
        $('#tconn-sv-form-backdrop').show();
        $form.show();
        formDirty = false;
    }

    function closeForm() {
        if (formDirty && !window.confirm(tconnSharedVocab.youHaveUnsavedChangesLeave)) {
            return;
        }
        formDirty = false;
        $form.hide();
        $('#tconn-sv-form-backdrop').hide();
    }

    // ---- ADD SOURCE (scope from tab button) ----
    $(document).on('click', '.tconn-sv-add-btn', function(){
        openForm($(this).data('scope') || 'full');
    });

    $('.tconn-sv-cancel-btn').on('click', closeForm);
    $('#tconn-sv-form-backdrop').on('click', closeForm);

    // Warn before leaving the page while the form is open with unsaved changes (the same
    // condition closeForm() asks about). A successful save clears formDirty before it reloads.
    $(window).on('beforeunload.tconnSv', function(e){
        if (!formDirty || !$form.is(':visible')) { return; }
        // Browsers show their own wording; the value only has to be non-empty.
        e.preventDefault();
        e.returnValue = true;
        return true;
    });

    // Esc key dismisses the form (with dirty check).
    $(document).on('keydown', function(e){
        if (27 === e.which && $form.is(':visible')) {
            closeForm();
        }
    });

    // ---- TAXONOMY DROPDOWN: populate from peer ----
    var tconnSvTaxCache   = {};
    var tconnSvTaxLoading = {}; // cacheKey -> pending selectAfterLoad (deduplicates concurrent calls)
    function loadTaxonomiesForPeer(peerSiteSlug, filterHierarchical, selectAfterLoad) {
        var $sel = $('#tconn-sv-taxonomy');
        var placeholder = filterHierarchical
            ? tconnSharedVocab.selectHierarchicalTaxonomy
            : tconnSharedVocab.selectTaxonomy;
        if (!peerSiteSlug) {
            $sel.empty().append($('<option>').val('').text(placeholder)).prop('disabled', true).data('loaded-for', '');
            $('#tconn-sv-term-search').val('').prop('disabled', true);
            return;
        }
        var cacheKey = peerSiteSlug + (filterHierarchical ? ':h' : ':a');
        // If an AJAX request for this key is already in-flight, update the pending
        // selectAfterLoad (last truthy value wins) and bail — one request is enough.
        if (tconnSvTaxLoading.hasOwnProperty(cacheKey)) {
            if (selectAfterLoad) { tconnSvTaxLoading[cacheKey] = selectAfterLoad; }
            return;
        }
        $sel.empty().append($('<option>').val('').text(placeholder)).prop('disabled', true);
        $('#tconn-sv-term-search').val('').prop('disabled', true);
        if (tconnSvTaxCache[cacheKey]) {
            fillTaxSelect($sel, tconnSvTaxCache[cacheKey], filterHierarchical, placeholder, peerSiteSlug, selectAfterLoad);
            return;
        }
        tconnSvTaxLoading[cacheKey] = selectAfterLoad;
        $('#tconn-sv-taxonomy-loading').show();
        $('.tconn-sv-save-btn').prop('disabled', true);
        $.post(ajaxurl, {action:'tconn_sv_fetch_remote_taxonomies', nonce:nonce, peer_site_slug:peerSiteSlug})
         .done(function(resp){
            var pendingSelect = tconnSvTaxLoading[cacheKey];
            delete tconnSvTaxLoading[cacheKey];
            if (resp.success) {
                tconnSvTaxCache[cacheKey] = resp.data;
                fillTaxSelect($sel, resp.data, filterHierarchical, placeholder, peerSiteSlug, pendingSelect);
            } else {
                $sel.empty().append($('<option>').val('').text(tconnSharedVocab.couldNotLoadTaxonomies));
            }
         })
         .fail(function(){
            delete tconnSvTaxLoading[cacheKey];
            $sel.empty().append($('<option>').val('').text(tconnSharedVocab.couldNotLoadTaxonomies));
         })
         .always(function(){ $('#tconn-sv-taxonomy-loading').hide(); $('.tconn-sv-save-btn').prop('disabled', false); });
    }
    var tconnSvUtilityTaxonomies = {nav_menu:1, wp_pattern_category:1, link_category:1, post_format:1};
    function fillTaxSelect($sel, taxonomies, filterHierarchical, placeholder, peerSiteSlug, selectAfterLoad) {
        $sel.empty().append($('<option>').val('').text(placeholder));
        var peerRunsTC = taxonomies.some(function(t){ return t.show_ui !== null; });
        taxonomies.forEach(function(t){
            if (t.show_ui === false) return;
            if (t.tconn_content === false) return;                           // TC peer: non-content menu
            if (t.tconn_content === null && tconnSvUtilityTaxonomies[t.slug]) return; // non-TC fallback
            if (filterHierarchical && !t.hierarchical) return;
            $sel.append($('<option>').val(t.slug).text(t.name));
        });
        $('#tconn-sv-sync-links-label').toggle(peerRunsTC);
        $sel.prop('disabled', false).data('loaded-for', peerSiteSlug || '');
        if (selectAfterLoad) {
            $sel.val(selectAfterLoad);
            $('#tconn-sv-term-search').prop('disabled', !$sel.val());
        }
        recheckAllPillWarnings();
    }
    $('#tconn-sv-peer').on('change', function(){
        var scope = $('#tconn-sv-active-scope').val();
        if (scope !== 'local_group' && scope !== 'remote_group') {
            loadTaxonomiesForPeer($(this).val(), scope === 'roots');
        }
        if (scope === 'remote_group') {
            loadRemoteGroupsForPeer($(this).val());
        }
    });
    $('#tconn-sv-taxonomy').on('change', function(){
        var hasTax = !!$(this).val();
        $('#tconn-sv-term-search').prop('disabled', !hasTax);
        if (!hasTax) { $('#tconn-sv-term-suggestions').hide().empty(); }
    });

    // ---- GROUP DROPDOWN: populate with local hierarchy ----
    var tconnSvGroupsLoaded = false;
    function loadLocalGroups() {
        if (tconnSvGroupsLoaded) return;
        var $sel = $('#tconn-sv-group-id');
        $.post(ajaxurl, {action:'tconn_sv_fetch_local_groups', nonce:nonce})
         .done(function(resp){
            if (!resp.success || !resp.data.length) { $('#tconn-sv-group-id').empty().append($('<option>').val('').text('— No groups found —')); return; }
            tconnSvGroupsLoaded = true;
            var groups = resp.data;
            $sel.empty().append($('<option>').val('').text(tconnSharedVocab.selectGroup));
            // Build tree.
            var byId = {}, roots = [];
            groups.forEach(function(g){ byId[g.id] = g; g.children = []; });
            groups.forEach(function(g){
                if (g.parent && byId[g.parent]) { byId[g.parent].children.push(g); }
                else { roots.push(g); }
            });
            function addOptions(nodes, depth) {
                nodes.forEach(function(g){
                    var prefix = depth > 0 ? Array(depth * 2 + 1).join(' ') + '└ ' : '';
                    $sel.append($('<option>').val(g.id).text(prefix + g.name));
                    if (g.children.length) addOptions(g.children, depth + 1);
                });
            }
            addOptions(roots, 0);
         });
    }

    // ---- REMOTE GROUP DROPDOWN: populate from peer (mirrors loadTaxonomiesForPeer pattern) ----
    var tconnSvRemoteGroupCache   = {};
    var tconnSvRemoteGroupLoading = {}; // peerSiteSlug -> pending selectAfterLoad
    function loadRemoteGroupsForPeer(peerSiteSlug, selectAfterLoad) {
        var $sel         = $('#tconn-sv-remote-group');
        var placeholder  = tconnSharedVocab.selectGroup;
        var placeholderFirst = tconnSharedVocab.selectPeerSiteFirst2;
        if (!peerSiteSlug) {
            $sel.empty().append($('<option>').val('').text(placeholderFirst))
                .prop('disabled', true).data('loaded-for', '');
            return;
        }
        if (tconnSvRemoteGroupLoading.hasOwnProperty(peerSiteSlug)) {
            if (selectAfterLoad) { tconnSvRemoteGroupLoading[peerSiteSlug] = selectAfterLoad; }
            return;
        }
        $sel.empty().append($('<option>').val('').text(placeholder)).prop('disabled', true);
        if (tconnSvRemoteGroupCache[peerSiteSlug] && $sel.data('loaded-for') === peerSiteSlug) {
            fillRemoteGroupSelect($sel, tconnSvRemoteGroupCache[peerSiteSlug], placeholder, peerSiteSlug, selectAfterLoad);
            return;
        }
        tconnSvRemoteGroupLoading[peerSiteSlug] = selectAfterLoad || '';
        $('#tconn-sv-remote-group-loading').show();
        $('.tconn-sv-save-btn').prop('disabled', true);
        $.post(ajaxurl, {action:'tconn_sv_fetch_remote_groups', nonce:nonce, peer_site_slug:peerSiteSlug})
         .done(function(resp){
            var pendingSelect = tconnSvRemoteGroupLoading[peerSiteSlug];
            delete tconnSvRemoteGroupLoading[peerSiteSlug];
            if (resp.success) {
                tconnSvRemoteGroupCache[peerSiteSlug] = resp.data;
                fillRemoteGroupSelect($sel, resp.data, placeholder, peerSiteSlug, pendingSelect);
            } else {
                $sel.empty().append($('<option>').val('').text(tconnSharedVocab.couldNotLoadGroups));
            }
         })
         .fail(function(){
            delete tconnSvRemoteGroupLoading[peerSiteSlug];
            $sel.empty().append($('<option>').val('').text(tconnSharedVocab.couldNotLoadGroups));
         })
         .always(function(){ $('#tconn-sv-remote-group-loading').hide(); $('.tconn-sv-save-btn').prop('disabled', false); });
    }
    function fillRemoteGroupSelect($sel, groups, placeholder, peerSiteSlug, selectAfterLoad) {
        $sel.empty().append($('<option>').val('').text(placeholder));
        var byId = {}, roots = [];
        groups.forEach(function(g){ byId[g.id] = g; g.children = []; });
        groups.forEach(function(g){
            if (g.parent && byId[g.parent]) { byId[g.parent].children.push(g); }
            else { roots.push(g); }
        });
        function addOptions(nodes, depth) {
            nodes.forEach(function(g){
                var prefix = depth > 0 ? Array(depth * 2 + 1).join(' ') + '└ ' : '';
                $sel.append(
                    $('<option>').val(g.slug)
                        .attr('data-group-id',   g.id)
                        .attr('data-group-name', g.name)
                        .text(prefix + g.name)
                );
                if (g.children.length) { addOptions(g.children, depth + 1); }
            });
        }
        addOptions(roots, 0);
        $sel.prop('disabled', false).data('loaded-for', peerSiteSlug || '');
        if (selectAfterLoad) { $sel.val(selectAfterLoad); }
    }

    // ---- TERM SEARCH AUTOCOMPLETE (roots/terms scope) ----
    var tconnSvTermTimer = null;
    $(document).on('input', '#tconn-sv-term-search', function(){
        var q = $(this).val().trim();
        var $ul = $('#tconn-sv-term-suggestions').hide().empty();
        clearTimeout(tconnSvTermTimer);
        if (q.length < 2) return;
        var peerSiteSlug  = $('#tconn-sv-peer').val();
        var taxonomy = $('#tconn-sv-taxonomy').val();
        if (!peerSiteSlug || !taxonomy) return;
        tconnSvTermTimer = setTimeout(function(){
            $('#tconn-sv-term-search').addClass('tconn-sv-term-searching');
            $.post(ajaxurl, {action:'tconn_sv_search_remote_terms', nonce:nonce, peer_site_slug:peerSiteSlug, taxonomy:taxonomy, q:q})
             .always(function(){ $('#tconn-sv-term-search').removeClass('tconn-sv-term-searching'); })
             .done(function(resp){
                if (!resp.success || !resp.data.length) return;
                var seen = {};
                var selected = {};
                $('#tconn-sv-roots-list .tconn-link-pill').each(function(){ selected[$(this).data('id')] = true; });
                resp.data.forEach(function(t){
                    if (seen[t.id] || selected[t.id]) return;
                    seen[t.id] = true;
                    $('<li>').text(t.name)
                        .css({display:'block', margin:0, padding:'6px 10px', cursor:'pointer', listStyle:'none', fontSize:'13px', lineHeight:'18px', color:'#32373c'})
                        .hover(function(){ $(this).css({background:'#0073aa', color:'#fff'}); }, function(){ $(this).css({background:'', color:'#32373c'}); })
                        .on('click', function(){
                            addRootPill(t.id, t.slug, t.name);
                            $('#tconn-sv-term-search').val('');
                            $ul.hide().empty();
                        })
                        .appendTo($ul);
                });
                $ul.show();
                $ul.css('overflowY', $ul[0].scrollHeight > 200 ? 'auto' : 'hidden');
             });
        }, 300);
    });
    $(document).on('keydown', '#tconn-sv-term-search', function(e){
        var $container = $('#tconn-sv-roots-list');
        var $pills     = $container.find('.tconn-link-pill');
        var val        = $(this).val();
        if (e.which === 8 && val === '' && $pills.length) {          // Backspace
            var $last = $pills.last();
            if ($last.hasClass('selected')) { $last.find('.tconn-link-pill-remove').trigger('click'); }
            else { $pills.removeClass('selected'); $last.addClass('selected'); }
            e.preventDefault();
        } else if (e.which === 37 && val === '' && $pills.length) {  // Left
            var $sel = $container.find('.tconn-link-pill.selected');
            if (!$sel.length) { $pills.last().addClass('selected'); }
            else {
                var $prev = $sel.prev('.tconn-link-pill');
                if ($prev.length) { $sel.removeClass('selected'); $prev.addClass('selected'); }
            }
            e.preventDefault();
        } else if (e.which === 39) {                                  // Right
            var $selR = $container.find('.tconn-link-pill.selected');
            if ($selR.length) {
                var $next = $selR.next('.tconn-link-pill');
                if ($next.length) { $selR.removeClass('selected'); $next.addClass('selected'); }
                else { $selR.removeClass('selected'); }
                e.preventDefault();
            }
        } else if (e.which === 46) {                                  // Delete
            var $selD = $container.find('.tconn-link-pill.selected');
            if ($selD.length) { $selD.find('.tconn-link-pill-remove').trigger('click'); e.preventDefault(); }
        } else {
            $pills.removeClass('selected');
        }
    });
    $(document).on('click', function(e){
        if (!$(e.target).closest('#tconn-sv-row-roots').length) { $('#tconn-sv-term-suggestions').hide(); }
    });

    function updateCoverageWarning() {
        $('#tconn-sv-coverage-warning').toggle(!!$('#tconn-sv-roots-list .tconn-sv-pill-warn').length);
    }

    function applyPillWarning($pill, termId) {
        $pill.find('.tconn-sv-pill-warn').remove();
        var scope  = $('#tconn-sv-active-scope').val();
        var editId = $('#tconn-sv-edit-id').val();
        if (scope !== 'roots' && scope !== 'terms') return;
        var peer = $('#tconn-sv-peer').val();
        var tax  = $('#tconn-sv-taxonomy').val();
        if (!peer || !tax) return;
        // For same-scope checks, only sources that appear before the current one have
        // higher priority. New sources are appended at the end, so all existing qualify.
        var currentIndex = editId
            ? (function(){ for (var i=0;i<existingSources.length;i++){ if (String(existingSources[i].id)===String(editId)) return i; } return existingSources.length; }())
            : existingSources.length;
        var coveringSource = existingSources.filter(function(s){
            return s.scope === 'full' && s.peer_site_slug === peer && s.taxonomy === tax && String(s.id) !== String(editId);
        })[0];
        if (!coveringSource) {
            coveringSource = existingSources.filter(function(s, i){
                return i < currentIndex
                    && s.scope === scope && s.peer_site_slug === peer && s.taxonomy === tax
                    && s.roots && s.roots.some(function(r){ return String(r.remote_term_id) === String(termId); });
            })[0];
        }
        if (coveringSource) {
            var peerLabel  = (tconnPeerSites[coveringSource.peer_site_slug] || {}).label || coveringSource.peer_site_slug;
            var scopeLabel = tconnSvI18n.scopeLabels[coveringSource.scope] || coveringSource.scope;
            var tip = (coveringSource.scope === 'full' ? tconnSvI18n.coverageWarning : tconnSvI18n.coverageWarningSameScope)
                .replace('%scope%', scopeLabel).replace('%peer%', peerLabel);
            $('<span class="tconn-sv-pill-warn">&#9888;</span>').attr('title', tip).prependTo($pill);
        }
    }

    function recheckAllPillWarnings() {
        $('#tconn-sv-roots-list .tconn-link-pill').each(function(){
            applyPillWarning($(this), $(this).data('id'));
        });
        updateCoverageWarning();
    }

    function addRootPill(termId, slug, name){
        if ($('#tconn-sv-roots-list [data-id="'+termId+'"]').length) return;
        var $pill = $('<span class="tconn-link-pill" style="cursor:default">').text(name || slug);
        $pill.attr({'data-id':termId, 'data-slug':slug, 'data-name':name});
        applyPillWarning($pill, termId);
        $('<button type="button" class="tconn-link-pill-remove">&times;</button>').appendTo($pill).on('click', function(){
            $pill.remove();
            updateCoverageWarning();
        });
        $pill.insertBefore($('#tconn-sv-term-search'));
        updateCoverageWarning();
    }

    // ---- SAVE ----
    $('.tconn-sv-save-btn').on('click', function(){
        var scope = $('#tconn-sv-active-scope').val();
        var roots = [];
        if ('roots' === scope || 'terms' === scope){
            $('#tconn-sv-roots-list .tconn-link-pill').each(function(){
                roots.push({remote_term_id:parseInt($(this).data('id')), remote_slug:$(this).data('slug'), remote_name:$(this).data('name')||''});
            });
            if (!roots.length){ alert(tconnSharedVocab.addAtLeastOneTerm); return; }
        }
        if ('local_group' === scope && !$('#tconn-sv-group-id').val()){
            alert(tconnSharedVocab.selectAHypertaxonomyGroup); return;
        }
        if ('remote_group' === scope && !$('#tconn-sv-remote-group').val()){
            alert(tconnSharedVocab.selectARemoteGroup); return;
        }
        var taxonomyOptional = (scope === 'local_group' || scope === 'remote_group');
        var payload = {
            action:             'tconn_sv_save',
            nonce:              nonce,
            id:                 $('#tconn-sv-edit-id').val(),
            sv_name:            $('#tconn-sv-name').val().trim(),
            sv_description:     $('#tconn-sv-description').val().trim(),
            peer_site_slug:            $('#tconn-sv-peer').val(),
            taxonomy:           taxonomyOptional ? '' : $('#tconn-sv-taxonomy').val().trim(),
            scope:              scope,
            roots:              JSON.stringify(roots),
            group_id:           ('local_group' === scope) ? parseInt($('#tconn-sv-group-id').val()||0) : 0,
            group_name:         ('local_group' === scope) ? $('#tconn-sv-group-id option:selected').text().replace(/^[\s└─]+/, '') : '',
            remote_group_slug:  ('remote_group' === scope) ? $('#tconn-sv-remote-group').val() : '',
            remote_group_id:    ('remote_group' === scope) ? parseInt($('#tconn-sv-remote-group option:selected').attr('data-group-id')||0) : 0,
            remote_group_name:  ('remote_group' === scope) ? ($('#tconn-sv-remote-group option:selected').attr('data-group-name') || '') : '',
            sync_descendants:   ('roots' === scope) ? 1 : ('local_group' === scope && $('#tconn-sv-group-sync-desc').is(':checked')) ? 1 : 0,
            misplacement:              $('input[name=tconn-sv-misplace]:checked').val(),
            orphan_action:             $('input[name=tconn-sv-orphan-action]:checked').val(),
            sync_interval:             $('#tconn-sv-interval').val(),
            relationship_delegation:   ('full' === scope && $('#tconn-sv-rel-delegation').is(':checked')) ? 1 : 0,
            cross_taxonomy_relationships: ('full' === scope && $('#tconn-sv-cross-taxonomy').is(':checked')) ? 1 : 0,
            sync_name:                 $('#tconn-sv-sync-name').is(':checked') ? 1 : 0,
            sync_description:          $('#tconn-sv-sync-description').is(':checked') ? 1 : 0,
            conflict_confirmed:        $('#tconn-sv-conflict-confirm').is(':checked') ? 1 : 0,
        };
        if (!payload.peer_site_slug){ alert(tconnSharedVocab.selectAPeerSite); return; }
        if (!taxonomyOptional && !payload.taxonomy){ alert(tconnSharedVocab.enterATaxonomy); return; }

        var $btn = $(this).prop('disabled', true);
        var $st  = $form.find('.tconn-sv-form-status').text(tconnSharedVocab.saving);

        function afterSave(id) {
            formDirty = false;
            closeForm();
            var triggerSync = !payload.id;
            if (!triggerSync && tconnSvEditOriginalRoots !== null) {
                var currentRoots = JSON.stringify(
                    $('#tconn-sv-roots-list .tconn-link-pill').map(function(){ return parseInt($(this).data('id')); }).get().sort()
                );
                triggerSync = (currentRoots !== tconnSvEditOriginalRoots);
            }
            if (triggerSync) {
                var params = new URLSearchParams(window.location.search);
                params.set('scope', activeTabScope());
                params.set('sync', id);
                location.href = location.pathname + '?' + params.toString();
            } else {
                reloadToCurrentTab();
            }
        }

        $.post(ajaxurl, payload).done(function(resp){
            if (resp.success){
                if (resp.data && resp.data.scope_warning){
                    if (window.confirm(resp.data.scope_warning + '\n\n' + tconnSharedVocab.continuePrompt)){
                        payload.conflict_confirmed = 1;
                        $.post(ajaxurl, payload).done(function(r2){ if (r2.success){ afterSave(r2.data.id); } else { $st.text((r2.data && r2.data.message)||tconnSharedVocab.error); $btn.prop('disabled',false); } });
                    } else { $st.text(''); $btn.prop('disabled',false); }
                } else if (resp.data && resp.data.conflicts && resp.data.conflicts.length){
                    $('#tconn-sv-conflict-area').show();
                    $st.text(tconnSharedVocab.reviewConflictsAboveThenSave);
                    $btn.prop('disabled',false);
                } else { afterSave(resp.data.id); }
            } else {
                $st.text((resp.data && resp.data.message) || tconnSharedVocab.error);
                $btn.prop('disabled',false);
            }
        }).fail(function(){ $st.text(tconnSharedVocab.requestFailed); $btn.prop('disabled',false); });
    });

    // ---- EDIT ----
    $(document).on('click', '.tconn-sv-edit-btn', function(){
        var src = $(this).data('source');
        if (typeof src === 'string') src = JSON.parse(src);
        $('#tconn-sv-form-title').text(tconnSharedVocab.editVocabularySource);
        $('#tconn-sv-edit-id').val(src.id);
        $('#tconn-sv-name').val(src.sv_name || '');
        $('#tconn-sv-description').val(src.sv_description || '');
        $('#tconn-sv-active-scope').val(src.scope);
        $('#tconn-sv-peer').val(src.peer_site_slug);
        $('input[name=tconn-sv-misplace][value="'+(src.misplacement||'flag')+'"]').prop('checked',true);
        $('input[name=tconn-sv-orphan-action][value="'+(src.orphan_action||'flag')+'"]').prop('checked',true);
        $('#tconn-sv-interval').val(src.sync_interval || 'daily');
        $('#tconn-sv-sync-name').prop('checked', src.sync_name !== false && src.sync_name !== 0);
        $('#tconn-sv-sync-description').prop('checked', src.sync_description !== false && src.sync_description !== 0);
        $('#tconn-sv-roots-list .tconn-link-pill').remove();
        if (('roots' === src.scope || 'terms' === src.scope) && src.roots){
            src.roots.forEach(function(r){ addRootPill(r.remote_term_id, r.remote_slug, r.remote_name || r.remote_slug); });
        }
        if ('local_group' === src.scope){
            loadLocalGroups();
            // Select group after a short delay to let the dropdown populate.
            setTimeout(function(){ $('#tconn-sv-group-id').val(src.group_id || ''); }, 400);
            $('#tconn-sv-group-sync-desc').prop('checked', !!src.sync_descendants);
        }
        if ('remote_group' === src.scope && src.remote_group_slug && src.peer_site_slug) {
            loadRemoteGroupsForPeer(src.peer_site_slug, src.remote_group_slug);
        }
        if ('full' === src.scope) {
            $('#tconn-sv-rel-delegation').prop('checked', !!src.relationship_delegation);
            $('#tconn-sv-cross-taxonomy').prop('checked', !!src.cross_taxonomy_relationships);
            $('#tconn-sv-cross-taxonomy-row').toggle(!!src.relationship_delegation);
        }
        configureFormForScope(src.scope, true);
        // Load taxonomy dropdown and select saved value once it arrives.
        var taxOptional = (src.scope === 'local_group' || src.scope === 'remote_group');
        if (!taxOptional && src.peer_site_slug) {
            loadTaxonomiesForPeer(src.peer_site_slug, src.scope === 'roots', src.taxonomy || '');
        }
        $('#tconn-sv-conflict-area').hide();
        $('#tconn-sv-form-backdrop').show();
        $form.show();
        formDirty = false;
        tconnSvEditOriginalRoots = ('roots' === src.scope || 'terms' === src.scope)
            ? JSON.stringify((src.roots || []).map(function(r){ return r.remote_term_id; }).sort())
            : null;
    });

    // ---- DELETE ----
    $(document).on('click', '.tconn-sv-delete-btn', function(){
        if (!window.confirm(tconnSharedVocab.removeThisSourceAllDelegation)) return;
        var $row = $(this).closest('tr');
        $.post(ajaxurl, {action:'tconn_sv_delete', nonce:$(this).data('nonce'), id:$(this).data('id')})
         .done(function(resp){
            if (resp.success){
                var warning = resp.data && resp.data.warning;
                var $tbody = $row.closest('tbody');
                $row.fadeOut(200, function(){
                    $(this).remove();
                    var scope   = $tbody.attr('id').replace('tconn-sv-tbody-', '');
                    var $tab    = $('#tconn-sv-tabs a[data-scope="' + scope + '"]');
                    var newCount = $tbody.find('tr').length;
                    $tab.find('span').remove();
                    if (newCount) { $tab.append($('<span style="margin-left:4px;background:#72aee6;color:#fff;border-radius:10px;padding:1px 7px;font-size:11px">').text(newCount)); }
                    if (warning) { alert(warning); }
                });
            } else { alert((resp.data && resp.data.message) || tconnSharedVocab.error); }
         });
    });

    // ---- SYNC NOW ----
    function tconnSvRunSync($btn) {
        var origText  = $btn.text();
        var $row      = $btn.closest('tr');
        var $siblings = $row.find('.tconn-sv-edit-btn, .tconn-sv-delete-btn');
        $btn.prop('disabled', true)
            .addClass('tconn-sv-syncing')
            .html('<span class="dashicons dashicons-update"></span> ' + tconnSharedVocab.syncing);
        $siblings.prop('disabled', true);
        $.ajax({type:'POST', url:ajaxurl, data:{action:'tconn_sv_sync', nonce:$btn.data('nonce'), id:$btn.data('id')}, timeout:120000})
         .done(function(resp){
            var msg, style;
            if (resp.success){
                var d = resp.data;
                msg = '✓ '+d.synced+' synced, '+d.created+' created, '+d.renamed+' renamed';
                if (d.skipped)         msg += ', '+d.skipped+' skipped';
                if (d.orphaned)        msg += ', '+d.orphaned+' orphaned';
                if (d.rel_rows)        msg += ', '+d.rel_rows+' relationship row(s) written';
                if (d.merge_proposals) msg += ', '+d.merge_proposals+' merge proposal(s) — reload to review';
                if (d.errors && d.errors.length) msg += ' — '+d.errors[0];
                $row.find('td').eq(3).text('just now');
                style = 'font-size:11px;margin-top:3px';
            } else {
                msg   = (resp.data && resp.data.message) || tconnSharedVocab.error;
                style = 'font-size:11px;margin-top:3px;color:#d63638';
            }
            $btn.closest('td').find('.tconn-sv-sync-result').remove();
            $btn.closest('td').append($('<div class="tconn-sv-sync-result description">').attr('style', style).text(msg));
            $btn.prop('disabled', false).removeClass('tconn-sv-syncing').text(origText);
            $siblings.prop('disabled', false);
         })
         .fail(function(jqXHR, textStatus){
            var msg = 'timeout' === textStatus
                ? tconnSharedVocab.syncTimedOutTheRemote
                : tconnSharedVocab.requestFailed;
            $btn.closest('td').find('.tconn-sv-sync-result').remove();
            $btn.closest('td').append($('<div class="tconn-sv-sync-result description">').attr('style','font-size:11px;margin-top:3px;color:#d63638').text(msg));
            $btn.prop('disabled', false).removeClass('tconn-sv-syncing').text(origText);
            $siblings.prop('disabled', false);
         });
    }
    $(document).on('click', '.tconn-sv-sync-now', function(){ tconnSvRunSync($(this)); });

    // Auto-sync after save: ?sync=<id> param triggers the matching row's sync.
    (function(){
        var params = new URLSearchParams(window.location.search);
        var syncId = params.get('sync');
        if (syncId) {
            params.delete('sync');
            history.replaceState(null, '', location.pathname + '?' + params.toString());
            var $syncBtn = $('.tconn-sv-sync-now[data-id="' + syncId + '"]');
            if ($syncBtn.length) { tconnSvRunSync($syncBtn); }
        }
    })();

    // ---- MERGE PROPOSAL ----
    $(document).on('click', '.tconn-sv-merge-btn', function(){
        if (!window.confirm(tconnSharedVocab.mergeThisOrphanedTermInto)) return;
        var $btn = $(this).prop('disabled', true);
        var $row = $btn.closest('tr');
        $.post(ajaxurl, {action:'tconn_sv_merge_proposal', nonce:$btn.data('nonce'), proposal_id:$btn.data('proposal-id')})
         .done(function(resp){
            if (resp.success){ $row.fadeOut(200, function(){ $(this).remove(); if (!$('#tconn-sv-merge-table tbody tr').length) { $('#tconn-sv-merge-section').remove(); } }); }
            else { alert((resp.data && resp.data.message)||tconnSharedVocab.error); $btn.prop('disabled',false); }
         }).fail(function(){ alert(tconnSharedVocab.requestFailed); $btn.prop('disabled',false); });
    });

    // ---- DISMISS MERGE ----
    $(document).on('click', '.tconn-sv-dismiss-merge', function(){
        var $btn = $(this).prop('disabled', true);
        var $row = $btn.closest('tr');
        $.post(ajaxurl, {action:'tconn_sv_dismiss_merge', nonce:$btn.data('nonce'), proposal_id:$btn.data('proposal-id')})
         .done(function(resp){
            if (resp.success){ $row.fadeOut(200, function(){ $(this).remove(); if (!$('#tconn-sv-merge-table tbody tr').length) { $('#tconn-sv-merge-section').remove(); } }); }
            else { alert((resp.data && resp.data.message)||tconnSharedVocab.error); $btn.prop('disabled',false); }
         }).fail(function(){ alert(tconnSharedVocab.requestFailed); $btn.prop('disabled',false); });
    });
});
