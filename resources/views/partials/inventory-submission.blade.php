@php
    $sameForm = old('submission_form') === ($operation ?? null);
    $token = $sameForm && \Illuminate\Support\Str::isUuid(old('submission_token'))
        ? old('submission_token') : (string) \Illuminate\Support\Str::uuid();
@endphp
<input type="hidden" name="submission_token" value="{{ $token }}" autocomplete="off">
@isset($operation)
    <input type="hidden" name="submission_form" value="{{ $operation }}">
    @if(session('transaction_review.route') === $operation)
        <label style="display:block;margin-bottom:12px">
            <input type="checkbox" style="width:auto" name="confirm_match" value="{{ session('transaction_review.key') }}">
            I checked the matching record and confirm this is a separate transaction.
        </label>
    @endif
@endisset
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
        window.addEventListener('submit', event => {
            if (event.target !== form || event.defaultPrevented) return;
            if (saving) {
                event.preventDefault();
                return;
            }
            saving = true;
            // Let validation and any session refresh finish before disabling the button.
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
