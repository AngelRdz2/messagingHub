@props(['options' => [], 'placeholder' => null])

@php
    $model = $attributes->wire('model')->value();
@endphp

<select {{ $attributes->class(['form-input pr-8', 'has-error' => $model && $errors->has($model)]) }}>
    @if ($placeholder !== null)
        <option value="">{{ $placeholder }}</option>
    @endif
    @foreach ($options as $value => $label)
        <option value="{{ $value }}">{{ $label }}</option>
    @endforeach
    {{ $slot }}
</select>
