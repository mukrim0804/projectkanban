<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Issue */
class IssueResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $positionStr = number_format((float) $this->position, 10, '.', '');
        $rawPos = is_string($this->position) && $this->position !== '' ? $this->position : $positionStr;

        return [
            'id' => $this->id,
            'column_id' => $this->column_id,
            'assignee_id' => $this->assignee_id,
            'ticket_code' => $this->ticket_code,
            'title' => $this->title,
            'description' => $this->description ?? '',
            'type' => $this->type,
            'priority' => $this->priority,
            'position' => $rawPos,
            'position_display' => number_format((float) $rawPos, 5, '.', ''),
            'assignee' => $this->whenLoaded('assignee', fn () => $this->assignee ? (new MemberResource($this->assignee))->resolve() : null),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
