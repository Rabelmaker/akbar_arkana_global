from pathlib import Path
import os
base = Path('/opt/rejify-staging')
source = Path('/opt/direkap/deploy/sumopod/Caddyfile').read_text()
fragment = (base / 'current/deploy/staging/Caddyfile.fragment').read_text()
marker = 'rejify.akbararkana.com {'
if source.count(marker) > 1:
    raise SystemExit('Multiple staging blocks; inspect before replacing.')
if marker in source:
    start = source.index(marker)
    # This managed block contains no braces inside quoted values or comments.
    depth = 0
    for index in range(start + len(marker) - 1, len(source)):
        if source[index] == '{': depth += 1
        elif source[index] == '}':
            depth -= 1
            if depth == 0:
                end = index + 1
                break
    else:
        raise SystemExit('Unbalanced staging block.')
    result = source[:start] + fragment.rstrip() + source[end:]
else:
    result = source.rstrip() + '\n\n' + fragment
candidate = base / 'Caddyfile.candidate'
candidate.write_text(result)
os.chmod(candidate, 0o600)
print('Staging Caddy candidate prepared; other domain blocks preserved.')
