<input type="hidden" name="submission_token" value="{{ \Illuminate\Support\Str::isUuid(old('submission_token')) ? old('submission_token') : (string) \Illuminate\Support\Str::uuid() }}" autocomplete="off">
<script>
    (() => {
        const form = document.currentScript.closest('form');
        let saving = false;
        let button;
        let label;
        function restore() {
            saving = false;
            if (button) {
                button.disabled = false;
                button.textContent = label;
                button = null;
            }
        }
        form.addEventListener('submit', event => {
            if (saving) {
                event.preventDefault();
                return;
            }
            saving = true;
            // Let the existing price, expiry and product checks finish first.
            setTimeout(() => {
                if (event.defaultPrevented || !saving) {
                    restore();
                    return;
                }
                button = form.querySelector('button[type="submit"]');
                if (button) {
                    label = button.textContent;
                    button.disabled = true;
                    button.textContent = 'Saving...';
                }
            }, 0);
        });
        window.addEventListener('pageshow', restore);
    })();
</script>
