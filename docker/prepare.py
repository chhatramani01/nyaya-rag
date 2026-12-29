"""Create local Compose secret files, preserving all existing values."""
import os,secrets
from pathlib import Path
directory=Path(__file__).resolve().parent.parent/'secrets'
if directory.is_symlink():raise SystemExit('Refusing symlink')
directory.mkdir(mode=0o700,exist_ok=True)
directory.chmod(0o700)
for name in 'app_key root_db app_db redis_key invite pinecone_host pinecone_key gemini_key groq_key openrouter_key'.split():
    p=directory/name
    if p.is_symlink():raise SystemExit('Refusing symlink')
    if not p.exists():
        with p.open('x') as f:
            if name in ('app_key','root_db','app_db','redis_key','invite'): f.write(secrets.token_hex(32)+'\n')
    # Parent directory is owner-only. Bind-mounted files must be readable by isolated service UIDs.
    p.chmod(0o444)
print('Local settings ready. Back up the secrets directory privately and preserve the app key.')
