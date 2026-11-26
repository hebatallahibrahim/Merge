<?php

namespace App\Crs\Models;

use Illuminate\Database\Eloquent\Model;

class Nationality extends Model
{
    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['code', 'name'];

    public $timestamps = false;

    public function projects()
    {
        return $this->belongsToMany(Project::class, 'nationality_project', 'nationality_code', 'project_id');
    }
}
