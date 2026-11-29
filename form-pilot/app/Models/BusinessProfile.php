<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;

class BusinessProfile extends Model
{
    use BelongsToUser;

    protected $fillable = ['user_id', 'name', 'legal_name', 'siret', 'email', 'address', 'vat_number'];
}
