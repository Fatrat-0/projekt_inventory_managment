@props(['fields', 'label', 'sorts', 'filters', 'help' => null])
@php($field = in_array($filters['sort_by'], $fields, true) ? $filters['sort_by'] : (in_array($filters['then_by'] ?? null, $fields, true) ? $filters['then_by'] : $fields[0]))
<x-listing-sort-heading :$field :$label :$sorts :$filters :$help {{ $attributes }} />
