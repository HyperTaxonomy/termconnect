/* TermConnect — warn before leaving a page with unsaved changes in a form marked
 * data-tconn-unsaved-guard.
 *
 * The form's values are compared with those it had when the page finished loading, so
 * undoing an edit clears the warning. Submitting the form turns the warning off.
 */
(function ($) {
    $(window).on('load', function () {
        var $forms = $('form[data-tconn-unsaved-guard]');
        if (!$forms.length) { return; }
        var baseline   = $forms.map(function () { return $(this).serialize(); }).get();
        var submitting = false;
        $forms.on('submit', function () { submitting = true; });
        $(window).on('beforeunload.tconnUnsavedGuard', function (e) {
            if (submitting) { return; }
            var changed = $forms.toArray().some(function (form, i) { return $(form).serialize() !== baseline[i]; });
            if (!changed) { return; }
            // Browsers show their own wording; the value only has to be non-empty.
            e.preventDefault();
            e.returnValue = true;
            return true;
        });
    });
})(jQuery);
