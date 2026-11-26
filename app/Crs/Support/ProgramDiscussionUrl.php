<?php

namespace App\Crs\Support;

use App\Crs\Filament\Resources\ProjectResource;
use App\Crs\Models\ProgramComment;
use Filament\Facades\Filament;

class ProgramDiscussionUrl
{
    public static function forComment(ProgramComment $comment): string
    {
        if (Filament::getCurrentPanel()?->getId() !== 'admin') {
            Filament::setCurrentPanel(Filament::getPanel('crs'));
        }

        return ProjectResource::getUrl('index', panel: 'admin') . '?' . http_build_query([
            'openProgram' => $comment->program_id,
            'window_tab' => 'discussion',
            'comment' => $comment->id
        ]);
    }
}
