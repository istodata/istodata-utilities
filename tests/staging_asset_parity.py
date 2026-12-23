"""Hash local CSS snapshots without invoking a remote shell."""
import hashlib
import html
import re
from pathlib import Path
from urllib.parse import urlsplit, parse_qsl, unquote


def capture(assets, directory, origin):
    prefix = '/wp-content/uploads/elementor/'
    if not isinstance(origin, str) or not re.fullmatch(r'https://[A-Za-z0-9.-]+', origin):
        raise ValueError('Expected the verified HTTPS origin')
    root = Path(directory)
    if not root.is_absolute() or root.drive.startswith('\\') or not root.is_dir():
        raise ValueError('Expected a local CSS snapshot directory')
    root = root.resolve(strict=True)
    records = []
    for asset in assets:
        url = html.unescape(asset)
        parts = urlsplit(url)
        if (parts.scheme, parts.netloc) != ('https', urlsplit(origin).netloc):
            continue
        if not parts.path.startswith(prefix) or not parts.path.endswith('.css'):
            continue
        relative = unquote(parts.path[len(prefix):])
        if any(not re.fullmatch(r'[a-zA-Z0-9_-][a-zA-Z0-9_.-]*', part)
               for part in relative.split('/')):
            raise ValueError('Invalid generated CSS path')
        file = (root / relative).resolve(strict=True)
        if not file.is_relative_to(root) or not file.is_file():
            raise ValueError('File outside CSS snapshot')
        data = file.read_bytes()
        records.append(dict(url=url, path=parts.path, bytes=len(data),
                            sha256=hashlib.sha256(data).hexdigest()))
    return records


def verify(reference, candidate):
    """Only audited ver-only changes with equal captured bytes are admissible."""
    a=reference['assets']; b=candidate['assets']
    assert len(a)==len(b), 'Asset count differs'
    ac={x['url']:x for x in reference['generated_css']}
    bc={x['url']:x for x in candidate['generated_css']}
    changes=[]
    for u,v in zip(a,b):
        u=html.unescape(u);v=html.unescape(v)
        if u!=v:
            x,y=urlsplit(u),urlsplit(v)
            assert x._replace(query='')==y._replace(query=''), 'Asset path/order differs'
            assert [(k,q) for k,q in parse_qsl(x.query, keep_blank_values=True) if k!='ver']==[(k,q) for k,q in parse_qsl(y.query, keep_blank_values=True) if k!='ver'], 'Non-version asset query differs'
            assert u in ac and v in bc, 'Non-generated-CSS URL changed'
            changes.append({'reference':u,'candidate':v,'sha256':ac[u]['sha256']})
        if u in ac or v in bc:
            assert u in ac and v in bc and ac[u]['sha256']==bc[v]['sha256'] and ac[u]['bytes']==bc[v]['bytes'], 'Generated CSS bytes differ: '+u
    return changes


if __name__ == '__main__':
    raise SystemExit('Offline library only. See tests/README.md and ISTODATA Infrastructure for approved dev access.')
