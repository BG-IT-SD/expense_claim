<?php

$searchableSources = array_filter(
    array_map('trim', explode(',', (string) env('MAP_PLACES_SEARCHABLE_SOURCES', ''))),
    static fn (string $source): bool => $source !== ''
);

return [
    // API results are stored only after a user selects them; Geoapify allows this with attribution.
    'searchable_sources' => array_values(array_unique([...$searchableSources, 'expense', 'geoapify'])),
];
