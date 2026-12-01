<?php

namespace App\Http\Controllers\Admin;

use App\Enums\HttpStatus;
use App\Enums\Permission;
use App\Helpers\Provider;
use App\Http\Controllers\Controller;
use App\Http\Resources\ConfigurationResource;
use Illuminate\Http\Request;
use Toneflix\DbConfig\Models\Configuration;

class ConfigurationController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        Permission::CONFIGURATION->authorize();

        return new ConfigurationResource(Configuration::notSecret()->get()
            ->when($request->boolean('group'), fn ($model) => $model->groupBy('group')));
    }

    /**
     * Display the specified resource.
     */
    public function show(string|int $id)
    {
        Permission::CONFIGURATION->authorize();

        $data = Configuration::where('key', $id)
            ->when(filter_var($id, FILTER_VALIDATE_INT), fn ($q) => $q->orWhere('id', $id))
            ->first();

        return new ConfigurationResource($data);
    }

    /**
     * Save the configuration.
     */
    public function store(Request $request)
    {
        Permission::MANAGE_CONFIGURATION->authorize();

        $rules = Configuration::all()->mapWithKeys(function ($conf) {
            $bounds = $conf->type === 'numeric' && $conf->max !== null ? ['min:0', "max:{$conf->max}"] : [];

            return [$conf->key => ['nullable', $conf->type, ...$bounds]];
        })->toArray();

        $valid = $this->validate($request, $rules);

        $config = Provider::config($valid);

        return (new ConfigurationResource(Configuration::notSecret()->orderBy('id')->get()
            ->when($request->boolean('group'), fn ($model) => $model->groupBy('group'))))
            ->additional(['config' => $config])
            ->respond(HttpStatus::ACCEPTED, __('Configuration Saved!'));
    }
}
