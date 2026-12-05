@props(['align' => 'left'])
<th scope="col" {{ $attributes->class([
    'sticky top-0',
    'text-left' => $align === 'left',
    'text-center' => $align === 'center',
    'data-table__number' => $align === 'right',
]) }}>{{ $slot }}</th>
