"""Keep SQLite sidecars present between short-lived PHP connections."""
import sqlite3
import time
from pathlib import Path

path = Path("/opt/panelix/data/panelix.sqlite3")
identity = path.stat()
db = sqlite3.connect(path.as_uri() + "?mode=rw", uri=True, isolation_level=None)
# No open read transaction: normal WAL checkpointing must continue.
db.execute("SELECT 1 FROM mail_domain LIMIT 1").fetchall()
while path.stat().st_ino == identity.st_ino:
    time.sleep(15)
db.close()
