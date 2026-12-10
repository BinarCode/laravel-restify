<?php

namespace Binaryk\LaravelRestify\Contracts;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

interface ActionLogable
{
    /**
     * @return MorphMany<Model, Model>
     */
    public function actionLogs();
}
