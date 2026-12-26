<?php

namespace App\Http\Queries;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class ApiQuery
{
    protected array $includes = [];
    protected array $fields = [];
    protected int $depth = 1;
    protected int $limit = 15;

    protected array $allowedIncludes = [];
    protected array $allowedFields = [];

    const MAX_DEPTH = 3;
    const MAX_LIMIT = 50;

    public function __construct(protected Request $request)
    {
        $this->parse();
    }

    public static function fromRequest(Request $request): self
    {
        return new self($request);
    }

    protected function parse(): void
    {
        $this->includes = array_filter(explode(',', $this->request->query('include', '')));
        $this->fields = array_filter(explode(',', $this->request->query('fields', '')));
        $this->depth = min((int) $this->request->query('depth', 1), self::MAX_DEPTH);
        $this->limit = min((int) $this->request->query('limit', 15), self::MAX_LIMIT);
    }

    public function validate(array $allowedIncludes = [], array $allowedFields = []): self
    {
        $this->allowedIncludes = $allowedIncludes;
        $this->allowedFields = $allowedFields;


        $this->includes = array_intersect($this->includes, $this->allowedIncludes);


        if (!empty($this->fields)) {
            $this->fields = array_intersect($this->fields, $this->allowedFields);
        }

        return $this;
    }

    public function includes(): array
    {
        return $this->includes;
    }

    public function fields(): array
    {
        return $this->fields;
    }

    public function depth(): int
    {
        return $this->depth;
    }

    public function limit(): int
    {
        return $this->limit;
    }
}
