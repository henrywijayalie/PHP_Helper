"""Optional developer test: requires Python Playwright, Chromium and internet access to the official jQuery CDN."""
from pathlib import Path
import subprocess, re, hashlib, base64, shutil
from urllib.request import urlopen
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parent.parent
source=root/'examples/component-demo/public'
html=subprocess.check_output(['php',str(source/'index.php')],text=True)
cdn=re.search(r'<script src="(https://code\.jquery\.com/jquery-4\.1\.0\.min\.js)" integrity="(sha256-[A-Za-z0-9+/=]+)" crossorigin="anonymous"></script>', html)
if not cdn:
    raise RuntimeError('Pinned CDN script tag missing from demo')
with urlopen(cdn.group(1), timeout=15) as response:
    if response.geturl() != cdn.group(1):
        raise RuntimeError('Unexpected CDN redirect')
    jquery=response.read(1024*1024+1)
if len(jquery)>1024*1024 or 'sha256-'+base64.b64encode(hashlib.sha256(jquery).digest()).decode('ascii') != cdn.group(2):
    raise RuntimeError('jQuery CDN integrity mismatch')
html=re.sub(r'<script\b[^>]*></script>', '',html)
html=re.sub(r'<link rel="stylesheet" href="[^"]+">','',html)
count=0
def check(ok,name):
    global count
    assert ok,name
    count+=1; print('PASS',name)
try:
    with sync_playwright() as p:
        system_chromium=shutil.which('chromium')
        browser=p.chromium.launch(executable_path=system_chromium,args=['--no-sandbox'])
        page=browser.new_page(); errors=[];page.on('pageerror',lambda e:errors.append(str(e)))
        page.set_content(html)
        page.add_script_tag(content=jquery.decode('utf-8'))
        check(page.evaluate('jQuery.fn.jquery')=='4.1.0','pinned jQuery version')
        check(page.evaluate('typeof jQuery.ajax === "function"'),'full build AJAX available')
        for name in ['component-helper.js','demo.js']:
            page.add_script_tag(content=(source/'assets'/name).read_text())
        for name in ['component-helper.css','demo.css']:
            page.add_style_tag(content=(source/'assets'/name).read_text())
        page.wait_for_function('window.Component !== undefined',timeout=5000)
        check(page.evaluate('Component.get("branch")')=='001','dropdown leading zeros')
        check(page.evaluate('Component.get("birthDate")')=='1995-05-21','date')
        check(page.evaluate('Component.get("meeting")')=='2026-12-08T15:30','datetime')
        check(page.evaluate('Component.get("status")')=='A','radio')
        check(page.evaluate('Component.get("isAdmin")') is False,'unchecked boolean')
        check(page.evaluate('Component.get("permissions")')==['READ'],'group array')
        check(page.evaluate('Component.validate("userForm").valid'),'valid form')
        page.locator('#fill').click();check(page.evaluate('Component.getData("userForm")')['permissions']==['READ','WRITE'],'set group and collect')
        check(page.evaluate('Component.get("isAdmin")') is True,'set checkbox')
        check(page.evaluate('Component.get("status")')=='I','set radio')
        page.evaluate('Component.set("branch",null)');check(page.evaluate('Component.get("branch")') is None,'empty null')
        check(not page.evaluate('Component.validate("userForm").valid'),'required validation')
        page.evaluate('Component.setDisabled("branch",true)');check('branch' not in page.evaluate('Component.getData("userForm")'),'disabled omitted')
        check(page.evaluate('Component.validate("userForm").valid'),'disabled skipped')
        page.evaluate('Component.setDisabled("branch",false)');page.evaluate('Component.set("branch","002")')
        page.evaluate('window.changes=0; $("#branch").on("phc:change",()=>changes++); Component.set("branch","001")');check(page.evaluate('changes')==1,'programmatic event once')
        page.select_option('#branch--input','002');check(page.evaluate('changes')==2,'native change event once')
        check(page.evaluate('''()=>{try{Component.set('branch','BAD');return false}catch(e){return Component.get('branch')==='002'}}'''),'unknown option preserves value')
        check(page.evaluate('''()=>{try{Component.set('birthDate','2025-02-29');return false}catch(e){return Component.get('birthDate')==='1995-05-21'}}'''),'invalid date preserves value')
        page.evaluate('Component.setOptions("branch",[{value:"X",label:"<img src=x onerror=alert(1)>"}],"X")');check(page.locator('#branch img').count()==0 and page.evaluate('Component.get("branch")')=='X','safe dynamic options')
        page.evaluate('Component.set("permissions",[])');check(not page.evaluate('Component.validate("userForm").valid'),'required checkbox group')
        check(not errors,'no browser errors')
        browser.close()
finally:
    pass
print(f'PASS {count} | FAIL 0')
