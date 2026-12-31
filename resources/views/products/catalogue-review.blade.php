@if ($errors->has('catalogue_review') && session('vip_catalogue_review'))
    <label style="display:flex;align-items:center;gap:8px;margin-bottom:16px">
        <input type="checkbox" name="catalogue_review" style="width:auto"
               value="{{ session('vip_catalogue_review') }}" autocomplete="off">
        I checked the packaging and existing products. Save these details as entered.
    </label>
@endif
