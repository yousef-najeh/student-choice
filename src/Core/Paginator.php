<?php

namespace App\Core;

/**
 * One page of a SELECT, read from ?page= (default 1) and ?per_page= (default
 * 20, max 1000). It renders either the plain paginator shape
 * ({current_page, data, last_page, total, ...}) or the resource shape
 * ({data, links, meta}), matching what each endpoint returned before.
 */
final class Paginator
{
    private const MAX_PER_PAGE = 1000;

    public array $items;

    private function __construct(
        array $items,
        public readonly int $total,
        public readonly int $page,
        public readonly int $perPage,
        private readonly string $path,
    ) {
        $this->items = $items;
    }

    /**
     * @param string $sql a full SELECT without ORDER BY/LIMIT, e.g. "SELECT * FROM majors"
     */
    public static function query(Request $request, string $sql, array $params = [], string $orderBy = '`id`'): self
    {
        $page = max(1, (int) $request->query('page', 1));
        $perPage = min(self::MAX_PER_PAGE, max(1, (int) $request->query('per_page', 20)));
        $offset = ($page - 1) * $perPage;

        $total = (int) DB::value("SELECT COUNT(*) FROM ($sql) AS `counted`", $params);
        $items = DB::select("$sql ORDER BY $orderBy LIMIT $perPage OFFSET $offset", $params);

        return new self($items, $total, $page, $perPage, url($request->path));
    }

    /** Apply $callback to every item (e.g. a resource's make()). */
    public function map(callable $callback): self
    {
        $this->items = array_map($callback, $this->items);

        return $this;
    }

    /** {current_page, data, first_page_url, from, last_page, ...}, the plain paginator shape. */
    public function toArray(): array
    {
        return [
            'current_page' => $this->page,
            'data' => $this->items,
            'first_page_url' => $this->pageUrl(1),
            'from' => $this->from(),
            'last_page' => $this->lastPage(),
            'last_page_url' => $this->pageUrl($this->lastPage()),
            'links' => $this->links(),
            'next_page_url' => $this->page < $this->lastPage() ? $this->pageUrl($this->page + 1) : null,
            'path' => $this->path,
            'per_page' => $this->perPage,
            'prev_page_url' => $this->page > 1 ? $this->pageUrl($this->page - 1) : null,
            'to' => $this->to(),
            'total' => $this->total,
        ];
    }

    /** {data, links, meta}, the shape paginated resource lists use. */
    public function toResource(): array
    {
        return [
            'data' => $this->items,
            'links' => [
                'first' => $this->pageUrl(1),
                'last' => $this->pageUrl($this->lastPage()),
                'prev' => $this->page > 1 ? $this->pageUrl($this->page - 1) : null,
                'next' => $this->page < $this->lastPage() ? $this->pageUrl($this->page + 1) : null,
            ],
            'meta' => [
                'current_page' => $this->page,
                'from' => $this->from(),
                'last_page' => $this->lastPage(),
                'links' => $this->links(),
                'path' => $this->path,
                'per_page' => $this->perPage,
                'to' => $this->to(),
                'total' => $this->total,
            ],
        ];
    }

    private function lastPage(): int
    {
        return max(1, (int) ceil($this->total / $this->perPage));
    }

    private function from(): ?int
    {
        return $this->items ? ($this->page - 1) * $this->perPage + 1 : null;
    }

    private function to(): ?int
    {
        return $this->items ? ($this->page - 1) * $this->perPage + count($this->items) : null;
    }

    private function pageUrl(int $page): string
    {
        $query = ['page' => $page];
        if ($this->perPage !== 20) {
            $query['per_page'] = $this->perPage;
        }

        return $this->path . '?' . http_build_query($query);
    }

    private function links(): array
    {
        $last = $this->lastPage();
        $links = [['url' => $this->page > 1 ? $this->pageUrl($this->page - 1) : null, 'label' => '&laquo; Previous', 'active' => false]];
        for ($i = 1; $i <= $last; $i++) {
            $links[] = ['url' => $this->pageUrl($i), 'label' => (string) $i, 'active' => $i === $this->page];
        }
        $links[] = ['url' => $this->page < $last ? $this->pageUrl($this->page + 1) : null, 'label' => 'Next &raquo;', 'active' => false];

        return $links;
    }
}
