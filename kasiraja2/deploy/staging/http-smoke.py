"""Synthetic staging HTTP smoke. TLS is always verified; no credentials are printed."""
import http.client
import json
import os
import re
from http.cookies import SimpleCookie
from pathlib import Path

DOMAIN = 'rejify.akbararkana.com'
CONNECT = os.environ.get('REJIFY_PROBE_CONNECT_HOST', DOMAIN)
BASE = Path('/opt/rejify-staging')
checks = []

class Session:
    def __init__(self):
        self.cookies = {}
        self.csrf = ''
    def call(self, path, body=None, method='GET', expected=200):
        connection = http.client.HTTPSConnection(CONNECT, timeout=20)
        headers = {'Host': DOMAIN, 'Origin': 'https://'+DOMAIN, 'Accept': 'application/json', 'Cookie': '; '.join(k+'='+v for k,v in self.cookies.items())}
        if self.csrf:
            headers['X-CSRF-TOKEN'] = self.csrf
        if body is not None:
            headers['Content-Type'] = 'application/json'
        connection.request(method, path, json.dumps(body) if body is not None else None, headers)
        response = connection.getresponse()
        raw = response.read().decode()
        for key,value in response.getheaders():
            if key.lower() == 'set-cookie':
                parsed = SimpleCookie(); parsed.load(value)
                self.cookies.update({k:v.value for k,v in parsed.items()})
        connection.close()
        match = re.search(r'name="csrf-token" content="([^"]+)"', raw)
        if match:
            self.csrf = match.group(1)
        if response.status != expected:
            raise RuntimeError(f'{method} {path}: expected {expected}, got {response.status}; '+raw[:200])
        checks.append({'method':method, 'path':path, 'status':response.status})
        try:
            return json.loads(raw)
        except json.JSONDecodeError:
            return raw
    def login(self, email):
        self.call('/login')
        self.call('/login', {'email':email, 'password':'CobaRejify2026!'}, 'POST')

anonymous = Session(); anonymous.call('/api/v1/session', expected=401)
owner = Session(); owner.login('budi.santoso@rejify.test')
context = owner.call('/api/v1/merchant-context')
shop = context['active_merchant_id']
owner.call('/api/v1/operations/'+str(shop)+'/customers')
owner.call('/api/v1/insights/'+str(shop)+'/dashboard')
owner.call('/api/v1/platform/dashboard', expected=403)
member = Session(); member.login('eko.prasetyo@rejify.test')
member.call('/api/v1/merchant-context')
member.call('/api/v1/operations/'+str(shop)+'/ingredients', expected=403)
marketing = Session(); marketing.login('dian.puspita@rejify.test')
marketing.call('/marketing')
marketing.call('/api/v1/referral')
marketing.call('/api/v1/platform/dashboard', expected=403)
marketing.call('/api/v1/platform/sandbox', {}, 'POST')
marketing.call('/api/v1/platform/sandbox/enter', {}, 'POST')
sandbox = marketing.call('/api/v1/merchant-context')
assert sandbox['active_merchant_id'] != shop
marketing.call('/api/v1/operations/'+str(shop)+'/customers', expected=404)
marketing.call('/api/v1/operations/'+str(sandbox['active_merchant_id'])+'/customers')
print(json.dumps({'connect_host':CONNECT,'application_host':DOMAIN,'tls_verified':True,'checks':checks},indent=2))
