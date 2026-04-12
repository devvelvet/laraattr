<?php

declare(strict_types=1);

namespace LaraAttr\Tests\Fixtures\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class VendorResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'label'      => 'Vendor: '.$this->name,
            'profile'    => $this->whenLoaded('profile', fn () => [
                'bio' => $this->profile?->bio,
            ]),
        ];
    }
}
