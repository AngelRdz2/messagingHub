@php
    $model = $attributes->wire('model')->value();
@endphp

<input {{ $attributes->class(['form-input', 'has-error' => $model && $errors->has($model)]) }} />
