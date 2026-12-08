# ComponentHelper V1

Reusable HTML components for native PHP 8.2+ applications. PHP renders escaped native form controls; component-helper.css standardizes style; component-helper.js provides a consistent jQuery-based API. No database connection, framework, Composer, Node.js, or mandatory CLI. jQuery is the only frontend dependency; load the pinned official jQuery 4.1.0 CDN full build before component-helper.js. The browser must be able to access code.jquery.com. Full build preserves AJAX.

## Installation

Keep PHP_Helper outside the public web root. Copy ComponentHelper/assets/component-helper.css and component-helper.js to the application's public assets directory. Include once per page:

~~~php
require_once __DIR__ . '/PHP_Helper/helper.php';
~~~

~~~html
<link rel="stylesheet" href="assets/component-helper.css">
<script src="https://code.jquery.com/jquery-4.1.0.min.js" integrity="sha256-hjRvPkFLO1JGZFMXGrzdpG6TlsHDyjp4PQeqLWRcMzk=" crossorigin="anonymous"></script>
<script src="assets/component-helper.js"></script>
~~~

Adjust URLs to the application base path. No implicit asset output or automatic global configuration from PHP. The example includes a copy of the CSS/JS for convenient deployment; when upgrading, copy the latest canonical assets again. For standalone PHP use, require ComponentHelper/ComponentHelper.php instead of the hub.

## PHP API

All methods return HTML strings; echo them in the intended form. Use a unique id for every component on a page, and a unique name for each component in a form. IDs and names must begin with a letter and contain only ASCII letters, digits, hyphens, underscores (1–80 chars). Reserve the generated suffix IDs --input and --0, --1, etc.; do not collide with other elements. Name defaults to id. All options use arrays of unique, nonempty string value and string label; convert database keys to strings deliberately (leading zero preserved). Null means no choice. Invalid defaults/options are rejected.

| Method | Parameters |
|---|---|
| dropdown | id, label, items, value=null, name=null, required=false, disabled=false, placeholder='Pilih...' |
| datePicker | id, label, value=null, name=null, required=false, disabled=false |
| dateTimePicker | id, label, value=null, name=null, required=false, disabled=false |
| radio | id, label, items, value=null, name=null, required=false, disabled=false |
| checkbox | id, label, checked=false, name=null, required=false, disabled=false |
| checkboxGroup | id, label, items, values=[], name=null, required=false, disabled=false |

~~~php
echo ComponentHelper::dropdown(
    id: 'branch',
    label: 'Cabang',
    items: [
        ['value'=>'001', 'label'=>'Jakarta'],
        ['value'=>'002', 'label'=>'Tangerang'],
    ],
    value: '001',
    required: true
);
echo ComponentHelper::dateTimePicker('meeting','Jadwal','2026-12-08T15:30');
echo ComponentHelper::radio('status','Status',[
    ['value'=>'A','label'=>'Aktif'],
    ['value'=>'I','label'=>'Nonaktif']
], 'A');
echo ComponentHelper::checkbox('isAdmin','Administrator', false);
echo ComponentHelper::checkboxGroup('permissions','Hak akses',[
    ['value'=>'READ','label'=>'Read'],
    ['value'=>'WRITE','label'=>'Write']
], ['READ']);
~~~

Date uses YYYY-MM-DD. Datetime uses YYYY-MM-DDTHH:mm (local civil time, no timezone conversion). Browser-native date/time picker appearance and locale differ across browsers; CSS standardizes the input shell, not the OS picker popup. Values should be validated and converted to the business timezone explicitly on the server. PHP rejects invalid dates and noncanonical defaults. Browser support for native date inputs is required.

## jQuery API

| Method | Behavior |
|---|---|
| Component.get(id) | Get typed value, even if disabled |
| Component.set(id, value, notify=true) | Update selection/value; invalid choice rejected; custom event by default |
| Component.setDisabled(id, bool) | Enable/disable whole component |
| Component.getData(formId) | Flat object keyed by component name; excludes disabled components and non-component inputs; duplicate enabled names rejected |
| Component.validate(formId) | {valid: boolean, invalid: string[]} using required and native browser constraints; checkbox group required means at least one selection |
| Component.setOptions(id, items, value=null, notify=true) | Replace dropdown options atomically after validating input; text-only rendering |

| Type | get() / getData() |
|---|---|
| dropdown, radio | string or null |
| datePicker | YYYY-MM-DD or null |
| dateTimePicker | browser ISO local string (normally minute precision) or null |
| checkbox | boolean |
| checkboxGroup | string[] in displayed option order |

~~~javascript
const branch = Component.get('branch');
const data = Component.getData('userForm');
Component.set('branch', '002');
Component.set('isAdmin', true);
Component.set('permissions', ['READ','WRITE']);

$('#branch').on('phc:change', function (event, value) {
    console.log(value);
});
~~~

Native change events and Component.set emit phc:change on the wrapper, not a synthetic native change event. notify=false suppresses the custom event. Use this event for dependent fields. The script must be loaded once. It works with dynamically inserted markup using delegated event handling. IDs refer to the wrapper, not its internal input. Reserve global window.Component for the library.

## Dynamic options / AJAX

An application-owned authenticated endpoint should return a JSON array of {value: string, label: string}. Never inject HTML received from the server. Handle empty data and network errors in the application.

~~~javascript
$.getJSON('api/branches.php')
    .done(function (rows) {
        Component.setOptions('branch', rows);
    })
    .fail(function () {
        console.error('Gagal mengambil cabang');
    });
~~~

To submit the form, first validate, then send the JSON result to the application's own endpoint. Include the CSRF token according to the application's convention. Component.getData excludes ordinary hidden inputs, including CSRF tokens.

~~~javascript
$('#userForm').on('submit', function (event) {
    event.preventDefault();
    const check = Component.validate('userForm');
    if (!check.valid) return;
    $.ajax({
        url: 'api/users.php',
        method: 'POST',
        contentType: 'application/json',
        data: JSON.stringify(Component.getData('userForm')),
        headers: {'X-CSRF-Token': csrfToken}
    });
});
~~~

These are integration examples, not implemented API endpoints in the static demo. CSRF, server-side validation, authorization, database access and license guard remain the application's responsibility. Native form submission differs from getData: unchecked checkbox is omitted, checked checkbox posts "1", multiple checks post name[], and disabled fields are omitted. For required checkbox groups use Component.validate explicitly; native form validation cannot express at-least-one across this group.

## Style

All CSS rules are scoped to .phc-field. Override CSS variables after loading the base stylesheet, e.g.

~~~css
.phc-field {
    --phc-accent: #245da8;
    --phc-border: #aeb9c9;
    --phc-text: #17263a;
    --phc-bg: #fff;
}
~~~

No global reset, no Bootstrap dependency. Existing application CSS can still override the component's appearance; verify against the actual theme. No searchable dropdown, custom calendar popup, async transport abstraction, or server-side data validation in V1.

## Tests

Historical baseline before CDN migration: PHP 8.4.24 CLI: 23/23 checks. Chromium 144 and jQuery 3.6.1: 21/21 checks on actual PHP-rendered HTML with scripts loaded in a real browser via Playwright. PHP 8.2/8.3, jQuery other versions, Firefox/Safari/mobile, HTTP deployment and accessibility audit not directly tested. The browser test does not test a live AJAX endpoint. CDN migration to jQuery 4.1.0: version and URL confirmed against official release announcement (17 November 2026); SRI value corroborated by published examples, but direct byte verification and runtime regression could not be performed because the test environment cannot resolve the CDN host. BrowserTest.py now downloads and checks the CDN artifact before testing. Developer test tooling only; Python/Playwright is not required by the app. If the application uses CSP, allow https://code.jquery.com in script-src. Do not disable SRI to work around integrity failures.

[Source](../ComponentHelper/ComponentHelper.php) · [Demo](../examples/component-demo/README.md) · [Test report](../ComponentHelper/TEST_REPORT.txt)
