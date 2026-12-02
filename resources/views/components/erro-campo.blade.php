@props(['campo'])

@error($campo)
    <p class="erro" role="alert">{{ $message }}</p>
@enderror
