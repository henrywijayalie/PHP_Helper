import http.server, ssl, tempfile, subprocess, threading, json, pathlib
from datetime import datetime, timedelta, timezone
root=pathlib.Path(__file__).resolve().parent.parent
zone=timezone(timedelta(hours=7))
end=datetime.now(zone).date()+timedelta(days=1)
expiry=int(datetime.combine(end+timedelta(days=1),datetime.min.time(),zone).timestamp())
with tempfile.TemporaryDirectory() as tmp:
 p=pathlib.Path(tmp)
 subprocess.run(['openssl','req','-x509','-newkey','rsa:2048','-nodes','-keyout',str(p/'key.pem'),'-out',str(p/'cert.pem'),'-days','1','-subj','/CN=localhost','-addext','subjectAltName=DNS:localhost'],check=True,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
 class Handler(http.server.BaseHTTPRequestHandler):
  hits=[]
  def log_message(self,*args): pass
  def do_POST(self):
   data=json.loads(self.rfile.read(int(self.headers['Content-Length'])))
   Handler.hits.append((self.path,data))
   if self.path=='/redirect':
    self.send_response(302); self.send_header('Location','/validate'); self.end_headers(); return
   if self.path=='/fail':
    self.send_response(503); self.end_headers(); return
   self.send_response(200); self.send_header('Content-Type','application/json'); self.end_headers()
   self.wfile.write(json.dumps({'valid':True,'status':'VALID','expiresAt':expiry,'expiresOn':end.isoformat()}).encode())
 server=http.server.ThreadingHTTPServer(('127.0.0.1',0),Handler)
 ctx=ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER); ctx.load_cert_chain(p/'cert.pem',p/'key.pem'); server.socket=ctx.wrap_socket(server.socket,server_side=True)
 thread=threading.Thread(target=server.serve_forever,daemon=True); thread.start()
 file=p/'license.lic'; php=root/'LicenseHelper/LicenseHelper.php'
 issuer=root/'examples/license-server/LicenseIssuer.php'
 token=subprocess.check_output(['php','-r',f'require "{issuer}"; echo LicenseIssuer::issue("COMP001","{(end-timedelta(days=2)).isoformat()}","{end.isoformat()}",bin2hex(random_bytes(32)));'],text=True); file.write_text(token+'\n')
 base=f'https://localhost:{server.server_port}'
 def run(path, trusted=True):
  args=['php']+(['-d',f'openssl.cafile={p/"cert.pem"}'] if trusted else [])+['-r',f'require "{php}"; $r=LicenseHelper::validateAtLogin("{file}","{base}{path}"); for($i=0;$i<100;$i++){{LicenseHelper::sessionStatus($r);}} echo json_encode($r);']
  return json.loads(subprocess.check_output(args,text=True))
 try:
  r=run('/validate'); assert r['valid'] and len(Handler.hits)==1 and Handler.hits[0][1]=={'token':token}; print('PASS verified HTTPS, exactly one POST for 100 session checks')
  r=run('/redirect'); assert not r['valid'] and len(Handler.hits)==2; print('PASS redirect not followed')
  r=run('/fail'); assert r['status']=='SERVER_UNAVAILABLE' and len(Handler.hits)==3; print('PASS HTTP 503 fail closed')
  r=run('/validate',False); assert r['status']=='SERVER_UNAVAILABLE' and len(Handler.hits)==3; print('PASS untrusted TLS certificate rejected')
 finally: server.shutdown(); server.server_close()
