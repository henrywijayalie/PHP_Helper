<?php

declare(strict_types=1);

/** HTML renderer; no output or global state on inclusion. */
final class ComponentHelper
{
    private static function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    private static function key(string $s): string
    {
        if (!preg_match('/\A[A-Za-z][A-Za-z0-9_-]{0,79}\z/', $s)) {
            throw new InvalidArgumentException('Invalid component ID/name.');
        }
        return self::e($s);
    }

    private static function options(array $items): array
    {
        $out = []; $seen = [];
        foreach ($items as $item) {
            if (!is_array($item) || !is_string($item['value'] ?? null) || !is_string($item['label'] ?? null)
                || $item['value'] === '' || isset($seen[$item['value']])) {
                throw new InvalidArgumentException('Options require unique nonempty string value and string label.');
            }
            $seen[$item['value']] = true;
            $out[] = $item;
        }
        return $out;
    }

    private static function chosen(array $items, array $values): void
    {
        foreach ($values as $value) {
            if (!is_string($value) || !in_array($value, array_column($items, 'value'), true)) {
                throw new InvalidArgumentException('Selected value not present in options.');
            }
        }
        if (count(array_unique($values, SORT_STRING)) !== count($values)) {
            throw new InvalidArgumentException('Duplicate selected value.');
        }
    }

    private static function wrap(string $id, string $name, string $kind, string $label, string $html, bool $required, bool $disabled, bool $group = false): string
    {
        $id = self::key($id); $name = self::key($name);
        $attrs = ' id="'.$id.'" class="phc-field" data-phc="'.$kind.'" data-phc-name="'.$name.'" data-phc-required="'.($required?'1':'0').'" data-phc-disabled="'.($disabled?'1':'0').'"';
        $title = self::e($label).($required?' <span class="phc-required" aria-hidden="true">*</span>':'');
        return $group
            ? '<fieldset'.$attrs.'><legend class="phc-label">'.$title.'</legend>'.$html.'</fieldset>'
            : '<div'.$attrs.'><label class="phc-label" for="'.$id.'--input">'.$title.'</label>'.$html.'</div>';
    }

    public static function dropdown(string $id, string $label, array $items, ?string $value = null, ?string $name = null, bool $required = false, bool $disabled = false, string $placeholder = 'Pilih...'): string
    {
        $name ??= $id; $items = self::options($items); self::chosen($items, $value === null?[]:[$value]);
        $html = '<select class="phc-control" id="'.self::key($id).'--input" name="'.self::key($name).'"'.($required?' required':'').($disabled?' disabled':'').'>';
        $html .= '<option value=""'.($value===null?' selected':'').'>'.self::e($placeholder).'</option>';
        foreach ($items as $item) {
            $html .= '<option value="'.self::e($item['value']).'"'.($item['value']===$value?' selected':'').'>'.self::e($item['label']).'</option>';
        }
        return self::wrap($id,$name,'dropdown',$label,$html.'</select>',$required,$disabled);
    }

    private static function temporal(string $kind, string $id, string $label, ?string $value, ?string $name, bool $required, bool $disabled): string
    {
        $name ??= $id;
        if ($value !== null) {
            $format = $kind==='date'?'Y-m-d':'Y-m-d\TH:i';
            $date = DateTimeImmutable::createFromFormat('!'.$format,$value,new DateTimeZone('UTC'));
            if ($date===false || $date->format($format)!==$value || (int)substr($value,0,4)<1 || strlen($value)!==($kind==='date'?10:16)) {
                throw new InvalidArgumentException('Invalid date/time value.');
            }
        }
        $html = '<input class="phc-control" type="'.$kind.'" id="'.self::key($id).'--input" name="'.self::key($name).'" value="'.self::e($value??'').'"'.($required?' required':'').($disabled?' disabled':'').'>';
        return self::wrap($id,$name,$kind,$label,$html,$required,$disabled);
    }

    public static function datePicker(string $id, string $label, ?string $value = null, ?string $name = null, bool $required = false, bool $disabled = false): string
    {
        return self::temporal('date',$id,$label,$value,$name,$required,$disabled);
    }

    public static function dateTimePicker(string $id, string $label, ?string $value = null, ?string $name = null, bool $required = false, bool $disabled = false): string
    {
        return self::temporal('datetime-local',$id,$label,$value,$name,$required,$disabled);
    }

    private static function choices(string $kind, string $id, string $label, array $items, array $values, ?string $name, bool $required, bool $disabled): string
    {
        $name ??= $id; $items = self::options($items); self::chosen($items,$values);
        if ($items===[]) throw new InvalidArgumentException('Choice groups require options.');
        $html='<div class="phc-choices">';
        foreach ($items as $i=>$item) {
            $inputId=self::key($id).'--'.$i;
            $html.='<label class="phc-choice" for="'.$inputId.'"><input type="'.($kind==='radio'?'radio':'checkbox').'" id="'.$inputId.'" name="'.self::key($name).($kind==='radio'?'':'[]').'" value="'.self::e($item['value']).'"'.(in_array($item['value'],$values,true)?' checked':'').($required&&$kind==='radio'?' required':'').($disabled?' disabled':'').'><span>'.self::e($item['label']).'</span></label>';
        }
        return self::wrap($id,$name,$kind,$label,$html.'</div>',$required,$disabled,true);
    }

    public static function radio(string $id, string $label, array $items, ?string $value = null, ?string $name = null, bool $required = false, bool $disabled = false): string
    {
        return self::choices('radio',$id,$label,$items,$value===null?[]:[$value],$name,$required,$disabled);
    }

    public static function checkbox(string $id, string $label, bool $checked = false, ?string $name = null, bool $required = false, bool $disabled = false): string
    {
        $name ??= $id;
        $html='<input type="checkbox" class="phc-check" id="'.self::key($id).'--input" name="'.self::key($name).'" value="1"'.($checked?' checked':'').($required?' required':'').($disabled?' disabled':'').'>';
        return self::wrap($id,$name,'checkbox',$label,$html,$required,$disabled);
    }

    public static function checkboxGroup(string $id, string $label, array $items, array $values = [], ?string $name = null, bool $required = false, bool $disabled = false): string
    {
        return self::choices('checkbox-group',$id,$label,$items,$values,$name,$required,$disabled);
    }
}
