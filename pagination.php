<?php

declare(strict_types=1);

function pagination_bounds(mixed $requestedPage, int $total, int $pageSize): array
{
    $pageSize = max(1, $pageSize);
    $pageCount = $total > 0 ? intdiv($total - 1, $pageSize) + 1 : 1;
    $page = is_int($requestedPage) || (is_string($requestedPage) && ctype_digit($requestedPage)) ? (int) $requestedPage : 1;

    return [
        'page' => min($pageCount, max(1, $page)),
        'page_count' => $pageCount,
        'page_size' => $pageSize,
        'total' => $total,
    ];
}

function pagination_url(string $path, int $page, array $query = [], string $fragment = ''): string
{
    if ($page > 1) {
        $query['pagina'] = $page;
    }
    return $path . ($query === [] ? '' : '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986)) . $fragment;
}
