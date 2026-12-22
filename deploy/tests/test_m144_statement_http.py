#!/usr/bin/env python3
"""HTTP acceptance against the isolated M144 router, never a live ERP."""
import sys
from urllib.request import urlopen
from urllib.error import HTTPError
from urllib.parse import urlparse

base = sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:18144'
assert urlparse(base).hostname in ('127.0.0.1', 'localhost'), 'Loopback fixture only'
checks = 0

def get(query):
    global checks
    try:
        response = urlopen(base + '/custom/chinaplanetcustomercenter/balance.php?' + query)
    except HTTPError as error:
        response = error
    assert response.headers.get('X-M144-Fixture') == 'synthetic-only'
    body = response.read().decode()
    assert 'Fatal error' not in body and 'Warning:' not in body
    checks += 1
    return response.status, body

status, own = get('projectid=10')
assert status == 200 and 'DEMO-10' in own and '100.00' in own
assert 'Published other-project cost' not in own and 'PRIVATE HIDDEN' not in own
assert 'CNY' not in own and 'OTHER-INVOICE' not in own
assert 'projectid=10' in own and 'currency=USD' in own
assert 'has not been published' in own
status, empty_project = get('projectid=14')
assert status == 200 and 'No published balance' in empty_project and '0.00' not in empty_project and 'CNY' not in empty_project
status, all_projects = get('')
assert status == 200 and '75.00' in all_projects
assert 'Published other-project cost' in all_projects
for query in ('projectid=11', 'projectid=12', 'projectid=99', 'projectid=-1', 'projectid[]=10'):
    status, denied = get(query)
    assert status == 403 and 'PRIVATE' not in denied and 'Published project receipt' not in denied
status, cash = get('projectid=10&published=1')
assert status == 200 and 'DEMO-10' in cash and '400.00' in cash
assert '500.00' in cash and 'PRIVATE source' not in cash and 'Published other-project cost' not in cash and 'PRIVATE HIDDEN' not in cash
status, empty = get('empty=1')
assert status == 200 and '0.00' not in empty and 'No published balance' in empty
print(f'M144 HTTP PASS {checks} scenarios: project scope, cash/credit separation, unpublished state, foreign/invalid denial and empty balance')
