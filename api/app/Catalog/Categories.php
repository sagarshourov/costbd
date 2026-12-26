<?php
namespace App\Catalog;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Categories
{
    public static function all()
    {
        return DB::table('categories')->orderBy('sort_order')->orderBy('id')->get();
    }

    public static function ids(string $slug): array
    {
        $rows = DB::table('categories')->get(['id','parent_id','slug']);
        $root = $rows->firstWhere('slug',$slug);
        if (!$root) return [];
        $groups = $rows->groupBy('parent_id');
        $ids = [$root->id];
        $seen=[$root->id=>true];
        for ($i=0; $i<count($ids); $i++) {
            foreach ($groups->get($ids[$i],[]) as $child) {
                if (isset($seen[$child->id])) continue;
                $seen[$child->id]=true;
                $ids[]=$child->id;
            }
        }
        return $ids;
    }

    public static function save(array $v): int
    {
        return DB::transaction(function () use ($v) {
            // Serialize changes so two simultaneous moves cannot create a cycle.
            $all = DB::table('categories')->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $id = (int)($v['id'] ?? 0);
            $old = $all->get($id);
            abort_if($id && !$old,404);
            $parent = array_key_exists('parent_id',$v) ? ($v['parent_id'] ? (int)$v['parent_id'] : null) : $old?->parent_id;
            $depth=1;
            for ($next=$parent; $next; $next=$all[$next]->parent_id) {
                abort_unless($all->has($next),422,'Choose an existing parent category.');
                abort_if($next===$id || ++$depth>3,422,'Choose a different parent. Three levels are supported.');
            }
            if ($id) {
                $children=$all->where('parent_id',$id)->keys()->all();
                $height=!$children ? 0 : ($all->whereIn('parent_id',$children,true)->isEmpty()?1:2);
                abort_if($height+$depth>3,422,'This move would create more than three category levels.');
            }
            $name=trim($v['name']);
            abort_if($name==='',422,'A name is required.');
            abort_if(DB::table('categories')->where('parent_id',$parent)->where('name',$name)->where('id','<>',$id)->exists(),422,'This parent already has a category with that name.');
            $data=['name'=>$name,'parent_id'=>$parent,'sort_order'=>$v['sort_order']??$old?->sort_order??100];
            if (array_key_exists('image',$v) || !$id) $data['image']=($v['image'] ?? null) ?: '/favicon.svg';
            if ($old) {
                DB::table('categories')->where('id',$id)->update($data);
                return $id;
            }
            $base=Str::limit(Str::slug($name),70,'') ?: 'category-'.substr(hash('sha256',$name),0,12);
            $slug=$base;
            for ($i=2; $all->containsStrict('slug',$slug); $i++) $slug=$base.'-'.$i;
            return DB::table('categories')->insertGetId($data+['slug'=>$slug]);
        },3);
    }

    public static function install(): int
    {
        return DB::transaction(function () {
            abort_if(DB::table('categories')->lockForUpdate()->first(),422,'The starter tree is only available for an empty category list.');
            $count=0;
            foreach (config('departments') as $name=>$groups) {
                $root=self::save(['name'=>$name,'sort_order'=>++$count]);
                foreach ($groups as $group=>$names) {
                    $child=self::save(['name'=>$group,'parent_id'=>$root,'sort_order'=>++$count]);
                    foreach ($names as $leaf) self::save(['name'=>$leaf,'parent_id'=>$child,'sort_order'=>++$count]);
                }
            }
            return $count;
        });
    }
}
