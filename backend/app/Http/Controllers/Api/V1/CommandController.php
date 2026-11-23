<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CommandResource;
use App\Models\Command;

class CommandController extends Controller
{
    public function show(Command $command): CommandResource
    {
        $this->authorize('view', $command->pond);

        return CommandResource::make($command);
    }
}
