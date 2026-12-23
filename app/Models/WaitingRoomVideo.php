<?php

namespace App\Models;

use Database\Factories\WaitingRoomVideoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** A video for the TVs in the waiting room. They play one after another, over and over. */
#[Fillable(['name', 'path', 'size'])]
class WaitingRoomVideo extends Model
{
    /** @use HasFactory<WaitingRoomVideoFactory> */
    use HasFactory;

    /** The largest video that can be uploaded. PHP has its own limit, in docker/php.ini. */
    public const MAX_MEGABYTES = 2000;

    /** The kinds of video that every browser can play, with the extension each is saved with. */
    public const TYPES = ['video/mp4' => 'mp4', 'video/webm' => 'webm'];

    protected static function booted(): void
    {
        static::creating(function (self $video) {
            $video->position = self::query()->max('position') + 1;
        });

        static::deleted(fn (self $video) => Storage::disk('public')->delete($video->path));
    }

    /**
     * The address of the file on this site. The web server sends it without starting PHP, because
     * a video that plays for an hour would otherwise keep one of PHP's few threads busy.
     */
    protected function url(): Attribute
    {
        return Attribute::get(fn () => '/storage/'.$this->path);
    }

    /** @param  Builder<self>  $query */
    public function scopeInOrder(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }
}
