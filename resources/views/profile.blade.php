<label>Name<input name="name" autocomplete="name" value="{{ old('name', auth()->user()?->name) }}" maxlength="80" required></label>
<label>Time zone
    <select name="timezone">
        @foreach(DateTimeZone::listIdentifiers() as $zone)
            <option @selected(old('timezone', auth()->user()?->timezone ?? 'UTC') === $zone)>{{ $zone }}</option>
        @endforeach
    </select>
</label>
