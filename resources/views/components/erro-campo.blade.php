@props(['campo'])

@error($campo)
    <div class="alerta alerta-erro" role="alert">{{ $message }}</div>
@enderror
