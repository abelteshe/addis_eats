<?php

namespace App\Imports;

use App\Models\Dish;
use Illuminate\Database\Eloquent\Model;
use Maatwebsite\Excel\Concerns\ToModel;

class DishImport implements ToModel
{
    public function model(array $row): Model|null
    {
        return new Dish([
            //
        ]);
    }
}
