<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Sprint 19D: an NCERT reference (book, chapter, page, lines) for a question or past question. Never the text. */
class NcertRef extends Model
{
    protected $fillable = ['linkable_type', 'linkable_id', 'book', 'chapter', 'page', 'line_from', 'line_to', 'status', 'source', 'confidence', 'reviewed_by'];

    public function linkable(): MorphTo
    {
        return $this->morphTo();
    }

    /** "Class 12 Physics Part I, chapter 9, page 214, lines 8–14" */
    public function label(): string
    {
        $b = config("ncert.books.{$this->book}");
        $lines = $this->line_from === $this->line_to ? "line {$this->line_from}" : "lines {$this->line_from}–{$this->line_to}";

        return $b ? "Class {$b['class']} {$b['title']}, chapter {$this->chapter}, page {$this->page}, {$lines}" : "{$this->book}, page {$this->page}, {$lines}";
    }

    public function overlaps(self $o): bool
    {
        return $this->book === $o->book && $this->page === $o->page && $this->line_from <= $o->line_to && $o->line_from <= $this->line_to;
    }
}
