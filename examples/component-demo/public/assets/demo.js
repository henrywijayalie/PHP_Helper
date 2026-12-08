(function ($) {
    'use strict';
    function show() { $('#output').text(JSON.stringify({validation: Component.validate('userForm'), data: Component.getData('userForm')}, null, 2)); }
    $('#userForm').on('submit', function (event) { event.preventDefault(); show(); });
    $('#fill').on('click', function () { Component.set('status', 'I'); Component.set('isAdmin', true); Component.set('permissions', ['READ','WRITE']); show(); });
    $('#replace').on('click', function () { Component.setOptions('branch', [{value:'003',label:'Bandung'},{value:'004',label:'Surabaya'}], '003'); show(); });
    $('#userForm').on('phc:change', show).on('reset', function () { setTimeout(show, 0); });
    show();
})(jQuery);
