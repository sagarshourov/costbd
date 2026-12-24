<?php

namespace App\Http\Controllers;

use Illuminate\Database\Query\Builder;

abstract class Controller
{
    protected function pageRows(Builder $query, string $key, array &$pages, array $columns=['*'])
    {
        $total=(clone $query)->count();
        $size=25;
        $last=max(1,(int)ceil($total/$size));
        $page=min($last,max(1,request()->integer($key.'_page',1)));
        $pages[$key]=compact('total','page','size','last');
        return $query->forPage($page,$size)->get($columns);
    }
}
