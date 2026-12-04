<?php

namespace Webwizardsusa\Tus\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

class Document extends Model
{
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['attachments' => 'array'];
    }
}
