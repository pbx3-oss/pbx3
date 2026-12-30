#!/usr/bin/env python3
"""Offline tests for serving-country installation, migration and fleet commissioning."""
import json
import os
import sqlite3
import subprocess
import tempfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
REPO = ROOT.parents[2]
CLI = ROOT / "php/utilities/serving-country.php"
SCRIPTS = ROOT / "scripts"
TMP = tempfile.TemporaryDirectory(prefix="pbx3-country-")
WORK = Path(TMP.name)
count = 0


def run(args, ok=True, env=None, data=None):
    e = os.environ.copy()
    for k in ("PBX3_COUNTRY", "PBX3_COUNTRY_CONFIG", "PBX3_SBC_EGRESS_FAILOVER_HOST"):
        e.pop(k, None)
    e["PBX3_SERVING_COUNTRY_CLI"] = str(CLI)
    e.update(env or {})
    p = subprocess.run(
        [str(a) for a in args],
        input=data if data is not None else "",
        text=True,
        stdout=subprocess.PIPE,
        stderr=subprocess.PIPE,
        env=e,
    )
    if (p.returncode == 0) != ok:
        raise AssertionError(f"{args}\nexit={p.returncode}\n{p.stdout}\n{p.stderr}")
    return p


def check(actual, expected):
    global count
    count += 1
    if actual != expected:
        raise AssertionError(f"expected {expected!r}, got {actual!r}")


def fresh(name):
    db = WORK / f"{name}.db"
    c = sqlite3.connect(db)
    for f in ("sqlite_create_instance.sql", "sqlite_create_tenant.sql"):
        c.executescript((ROOT / "db/db_sql" / f).read_text())
    c.execute("INSERT INTO globals(id,pkey) VALUES ('g','global')")
    c.execute("INSERT INTO cluster(id,pkey,shortuid) VALUES ('t','default','default1')")
    c.commit()
    c.close()
    return db


def row(db, sql):
    with sqlite3.connect(db) as c:
        return c.execute(sql).fetchone()


def prepare(name, country=None, config=None, ok=True):
    out = WORK / f"{name}.json"
    env = {}
    if country is not None:
        env["PBX3_COUNTRY"] = country
    if config is not None:
        cfg = WORK / f"{name}-config.json"
        cfg.write_text(json.dumps(config))
        env["PBX3_COUNTRY_CONFIG"] = str(cfg)
    run(["php", CLI, "prepare", out], ok=ok, env=env)
    return out


def cli(command, db, *args, ok=True, data=None):
    return run(["php", CLI, command, db, *args], ok=ok, data=data)


def seed(db):
    run(["bash", SCRIPTS / "seed-fleet-egress-trunk.sh", db])


try:
    prepare("missing", ok=False)
    prepare("unsupported", "ES", ok=False)
    prepare("custom-missing", "CUSTOM", ok=False)

    expected = {
        "GB": (44, "999 112", "00:+ 0:+44"),
        "IE": (353, "112 999", "00:+ 0:+353"),
        "US": (1, "911", None),
        "CA": (1, "911", None),
        "FR": (33, "15 17 18 112", "00:+ 0:+33"),
        "DE": (49, "110 112", "00:+ 0:+49"),
        "NL": (31, "112", "00:+ 0:+31"),
    }
    for country, (cc, emergency, transform) in expected.items():
        db = fresh(country)
        cli("pending", db)
        seed(db)
        check(row(db, "SELECT transform FROM trunks WHERE pkey='Egress'"), ("",))
        cli("check", db, ok=False)
        selected = prepare(country, country)
        cli("check", db, selected)
        cli("apply", db, selected)
        check(row(db, "SELECT countrycode,emergency,serving_country,language FROM cluster"),
              (cc, emergency, country, "en-gb"))
        actual = row(db, "SELECT transform FROM trunks WHERE pkey='Egress'")[0]
        if transform:
            check(actual, transform)
        else:
            check(actual.startswith("011:+ 1:+1 2:+12"), True)
        with sqlite3.connect(db) as c:
            c.execute("UPDATE trunks SET transform='00:+'")
            c.execute("UPDATE cluster SET emergency='112'")
        cli("apply", db, selected)
        seed(db)
        check(row(db, "SELECT transform FROM trunks WHERE pkey='Egress'"), ("00:+",))
        check(row(db, "SELECT emergency FROM cluster"), ("112",))
        other = prepare("other", "FR" if country != "FR" else "DE")
        cli("apply", db, other, ok=False)

    custom = {
        "name": "Australia",
        "dial_code": "61",
        "national_prefix": "0",
        "international_prefix": "0011",
        "dialplan": "_0XXXXXXXXX _0011XXX.",
        "emergency": "000 112",
    }
    db = fresh("custom")
    cli("pending", db)
    cli("apply", db, prepare("custom", "CUSTOM", custom))
    seed(db)
    check(row(db, "SELECT transform FROM trunks WHERE pkey='Egress'"), ("0011:+ 0:+61",))
    check(row(db, "SELECT serving_country_prefixes FROM cluster"), ("0011:0",))

    deferred = fresh("deferred")
    cli("pending", deferred)
    cli("apply", deferred, prepare("deferred", "DEFER"))
    check(cli("status", deferred).stdout.strip(), "pending|")

    legacy = fresh("legacy")
    with sqlite3.connect(legacy) as c:
        for table, cols in {
            "globals": ["serving_country_state", "serving_country", "serving_country_config"],
            "cluster": ["serving_country", "serving_country_config", "serving_country_prefixes"],
        }.items():
            for col in cols:
                c.execute(f"ALTER TABLE {table} DROP COLUMN {col}")
    seed(legacy)
    for _ in range(2):
        run(["sh", SCRIPTS / "apply-sqlite-add-serving-country.sh", legacy])
    check(cli("status", legacy).stdout.strip(), "legacy|")
    check(row(legacy, "SELECT countrycode,emergency FROM cluster"), (44, "999 112 911"))
    check(row(legacy, "SELECT transform FROM trunks WHERE pkey='Egress'"), ("00:+ 0:+44",))
    cli("apply", legacy, WORK / "FR.json", ok=False)

    # Run the installer's actual preflight against temporary paths.
    installer = (SCRIPTS / "installer.sh").read_text()
    preflight = installer.split("# Need to create the work directories", 1)[0]
    preflight = preflight.replace(". /opt/pbx3/scripts/bashconfig", "")
    pre = WORK / "preflight.sh"
    pre.write_text(preflight + '\necho preflight-ok\n')
    env = {"SYSPATH": str(ROOT), "SYSDB": str(WORK / "absent.db")}
    run(["bash", pre], ok=False, env=env)
    check(run(["bash", pre], env={**env, "PBX3_COUNTRY": "IE"}).stdout.strip(), "preflight-ok")
    check(run(["bash", pre], env={**env, "SYSDB": str(legacy)}).stdout.strip(), "preflight-ok")
    run(["bash", pre], ok=False, env={**env, "SYSDB": str(deferred)})

    # Fleet commissioning helpers, with SSH redirected to the temporary database.
    helper = REPO / "pbx3-directory/tools/lib/onboard-common.sh"
    fleet = r'''
source "$1"
DB="$2"
remote() {
  local cmd="$*"
  cmd="${cmd//sudo /}"
  cmd="${cmd//\/opt\/pbx3\/db\/sqlite.db/$DB}"
  cmd="${cmd//\/opt\/pbx3\/php\/utilities\/serving-country.php/$CLI}"
  bash -c "$cmd"
}
onboard_ssh_read() { remote "$@"; }
onboard_ssh_write() { remote "$@"; }
onboard_country_preflight
onboard_country_apply
'''
    fleet_script = WORK / "fleet.sh"
    fleet_script.write_text(fleet)

    def commission(database, country=None, ok=True, dry=False):
        e = {"CLI": str(CLI)}
        if country:
            e["PBX3_COUNTRY"] = country
        if dry:
            e["ONBOARD_DRY_RUN"] = "1"
        return run(["bash", fleet_script, helper, database], ok=ok, env=e)

    commission(deferred, ok=False)
    commission(deferred, "CA", dry=True)
    check(cli("status", deferred).stdout.strip(), "pending|")
    commission(deferred, "CA")
    check(cli("status", deferred).stdout.strip(), "selected|CA")
    commission(deferred)
    commission(deferred, "US", ok=False)
    commission(legacy)

    for name in ("scripts/seed-fleet-egress-trunk.sh", "pbx3-directory/tools/seed-fleet-egress-trunk.sh"):
        check((REPO / name).read_bytes(), (SCRIPTS / "seed-fleet-egress-trunk.sh").read_bytes())

    print(f"PASS: serving country ({count} checks)")
finally:
    TMP.cleanup()
