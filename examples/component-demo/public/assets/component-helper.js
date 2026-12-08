/* ComponentHelper V1 — requires jQuery 3.x/4.x compatible APIs. */
(function ($) {
    'use strict';
    if (!$ || !$.fn) throw new Error('ComponentHelper requires jQuery.');
    function field(id) {
        const node = document.getElementById(id);
        if (!node || !node.hasAttribute('data-phc')) throw new Error('Unknown component: ' + id);
        return $(node);
    }
    function inputs($field) { return $field.find('input,select'); }
    function kind($field) { return $field.attr('data-phc'); }
    function disabled($field) { return $field.attr('data-phc-disabled') === '1' || inputs($field).first().is(':disabled'); }
    function get(id) {
        const $f = field(id), $i = inputs($f), k = kind($f);
        if (k === 'checkbox') return $i.prop('checked');
        if (k === 'checkbox-group') return $i.filter(':checked').map(function () { return this.value; }).get();
        const v = k === 'radio' ? $i.filter(':checked').val() : $i.val();
        return v === '' || v == null ? null : v;
    }
    function change($f) { $f.trigger('phc:change', [get($f.attr('id'))]); }
    function set(id, value, notify = true) {
        const $f = field(id), $i = inputs($f), k = kind($f);
        if (k === 'checkbox') {
            if (typeof value !== 'boolean') throw new TypeError('Checkbox expects boolean.');
            $i.prop('checked', value);
        } else if (k === 'radio' || k === 'checkbox-group' || k === 'dropdown') {
            const list = k === 'checkbox-group' ? value : (value === null ? [] : [value]);
            if (!Array.isArray(list) || list.some(v => typeof v !== 'string' || v === '') || new Set(list).size !== list.length) throw new TypeError('Invalid choice value.');
            const $options = k === 'dropdown' ? $i.find('option') : $i;
            const available = $options.map(function () { return this.value; }).get();
            if (list.some(v => !available.includes(v))) throw new RangeError('Unknown choice value.');
            if (k === 'dropdown') $i.val(value === null ? '' : value);
            else $i.each(function () { this.checked = list.includes(this.value); });
        } else {
            if (value !== null && typeof value !== 'string') throw new TypeError('Date/time expects string or null.');
            const before = $i.val(), next = value === null ? '' : value;
            $i.val(next);
            if ($i.val() !== next) { $i.val(before); throw new RangeError('Invalid canonical date/time.'); }
        }
        if (notify) change($f);
    }
    function setDisabled(id, state) {
        if (typeof state !== 'boolean') throw new TypeError('Disabled expects boolean.');
        const $f = field(id);
        $f.attr('data-phc-disabled', state ? '1' : '0');
        inputs($f).prop('disabled', state);
    }
    function getData(formId) {
        const form = document.getElementById(formId);
        if (!form || form.tagName !== 'FORM') throw new Error('Unknown form.');
        const result = Object.create(null);
        $(form).find('[data-phc]').each(function () {
            const $f = $(this), name = $f.attr('data-phc-name');
            if (disabled($f)) return;
            if (Object.hasOwn(result, name)) throw new Error('Duplicate component name: ' + name);
            result[name] = get(this.id);
        });
        return result;
    }
    function validate(formId) {
        const form = document.getElementById(formId);
        if (!form || form.tagName !== 'FORM') throw new Error('Unknown form.');
        const invalid = [];
        $(form).find('[data-phc]').each(function () {
            const $f = $(this), v = get(this.id);
            if (disabled($f)) return;
            const empty = v === null || v === false || (Array.isArray(v) && v.length === 0);
            if (($f.attr('data-phc-required') === '1' && empty) || inputs($f).toArray().some(el => !el.checkValidity())) invalid.push(this.id);
        });
        return {valid: invalid.length === 0, invalid: invalid};
    }
    function setOptions(id, items, value = null, notify = true) {
        const $f = field(id);
        if (kind($f) !== 'dropdown' || !Array.isArray(items)) throw new TypeError('Dropdown options must be an array.');
        const seen = new Set();
        items.forEach(item => {
            if (!item || typeof item.value !== 'string' || item.value === '' || typeof item.label !== 'string' || seen.has(item.value)) throw new TypeError('Invalid or duplicate option.');
            seen.add(item.value);
        });
        if (value !== null && !seen.has(value)) throw new RangeError('Unknown selected option.');
        const $select = inputs($f), placeholder = $select.find('option[value=""]').first().text();
        $select.empty().append(new Option(placeholder, ''));
        items.forEach(item => $select.append(new Option(item.label, item.value)));
        set(id, value, notify);
    }
    $(document).on('change.phc', '[data-phc] input,[data-phc] select', function () { change($(this).closest('[data-phc]')); });
    window.Component = Object.freeze({get, set, setDisabled, getData, validate, setOptions});
})(window.jQuery);
