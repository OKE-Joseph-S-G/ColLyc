<?php

namespace App\Http\Controllers;

use App\Http\Resources\NiveauResource;
use App\Models\Niveau;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class NiveauController extends Controller
{
    /** @return AnonymousResourceCollection<NiveauResource> */
    public function index(): AnonymousResourceCollection
    {
        return NiveauResource::collection(
            Niveau::query()->orderBy('ordre')->get(),
        );
    }
}
