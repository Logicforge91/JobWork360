<div class="job-fields">
<label>External reference<input name="external_ref" value="{{ old('external_ref',$d->external_ref??'') }}" maxlength="120"></label>
<label>Transporter name<input name="transporter" value="{{ old('transporter',$transport['name']??'') }}" maxlength="160"></label>
<label>Vehicle registration<input name="vehicle" value="{{ old('vehicle',$transport['vehicle']??'') }}" maxlength="80"></label>
</div>
