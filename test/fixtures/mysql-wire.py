#!/usr/bin/env python3
"""Private scripted MySQL peer for the native mysqli and Core wrapper tests.

It never executes SQL. Only the fixed synthetic commands below are accepted.
"""
import json
import os
import re
from pathlib import Path
import socketserver
import struct
import subprocess
import sys
import tempfile
import threading


def field(value):
    if value is None:
        return b"\xfb"
    data = str(value).encode("ascii")
    return bytes([len(data)]) + data


class Peer(socketserver.StreamRequestHandler):
    def packet(self, payload, sequence):
        self.wfile.write(struct.pack("<I", len(payload))[:3] + bytes([sequence]) + payload)

    def receive(self):
        header = self.rfile.read(4)
        return self.rfile.read(int.from_bytes(header[:3], "little")) if header else b""

    def rows(self, columns, row):
        eof = b"\xfe\0\0\x02\0"
        self.packet(bytes([len(columns)]), 1)
        for seq, name in enumerate(columns, 2):
            self.packet(b"".join(map(field, ("def", "", "", "", name, "")))
                        + b"\x0c\x21\0\xff\0\0\0\xfd\0\0\0\0\0", seq)
        seq = len(columns) + 2
        self.packet(eof, seq)
        if row is not None:
            seq += 1
            self.packet(b"".join(map(field, row)), seq)
        self.packet(eof, seq + 1)

    def handle(self):
        with self.server.lock:
            self.server.counter += 1
            self.thread = self.server.counter
        caps = 0x0008a20d  # protocol 4.1, secure connection, plugin auth
        hello = (b"\x0a8.4.13\0" + struct.pack("<I", self.thread) + b"abcdefgh\0"
                 + struct.pack("<HBHH", caps & 0xffff, 33, 2, caps >> 16)
                 + b"\x15" + b"\0" * 10 + b"ijklmnopqrst\0mysql_native_password\0")
        ok = b"\0\0\0\x02\0\0\0"
        self.packet(hello, 0)
        if not self.receive():
            return
        self.packet(ok, 2)
        self.mode = "mysql"
        self.schema = "fixture"
        self.completion = 0
        self.active = False
        self.event = 100
        self.state = None
        self.profile = None
        self.batch = {0: "47"}
        self.replacement = {}
        self.batch_fault = ""
        self.check_mode = ""
        self.save = self.release = 0
        while True:
            command = self.receive()
            if not command or command[0] == 1:
                return
            if command[0] != 3:
                raise AssertionError("Unexpected synthetic protocol command")
            sql = command[1:].decode("ascii")
            if sql.startswith("SAVEPOINT msm_"):
                sql = "SAVEPOINT"
            if sql.startswith("RELEASE SAVEPOINT msm_"):
                sql = "RELEASE SAVEPOINT"
            with self.server.lock, self.server.log.open("a") as log:
                log.write(f"{self.thread} {sql}\n")
            schema_column = ", DATABASE() AS msm_schema"
            inline_schema = sql.startswith("SELECT code, deposit_percent" + schema_column + " FROM test_c_payment_term ")
            lookup = sql.replace(schema_column, "", 1) if inline_schema else sql.removesuffix(schema_column)
            response = self.query(lookup)
            if (inline_schema or sql.endswith(schema_column)) and isinstance(response, tuple):
                columns, row = response
                schema = "other" if self.check_mode == "sample-schema" and "PS_CURRENT_THREAD_ID" in sql else self.schema
                response = (*columns, "msm_schema"), (*row, schema) if row is not None else None
            if response is None:
                affected = getattr(self, "batch_affected", 1) if "ON DUPLICATE KEY UPDATE" in sql else 1
                self.packet(b"\0" + bytes([affected]) + ok[2:] if sql.startswith("INSERT INTO llx_const") else ok, 1)
                if self.completion == 2 and sql in ("COMMIT", "ROLLBACK"):
                    return  # Acknowledge before terminating the native connection.
            elif isinstance(response, int):
                self.packet(b"\xff" + struct.pack("<H", response) + b"#HY000Synthetic refusal", 1)
            else:
                self.rows(*response)

    def query(self, sql):
        if sql.startswith("TEST CHECK "):
            self.check_mode = sql[11:]
            if self.check_mode.startswith("maria"):
                self.mode = "mariadb"
            if self.check_mode in ("both", "mismatch", "logger", "session", "non-rr", "active", "sample-cid", "sample-schema", "sample-ac", "wrong-event", "bad-event"):
                self.state = "COMMITTED"
            if self.check_mode == "mismatch":
                self.profile = json.dumps({"version": 1, "family": "mysql", "profile": "CoreGuarded", "nonce": "a" * 32})
            if self.check_mode == "invalid-profile":
                self.profile = "<unsafe-profile-data>"
        elif sql.startswith("TEST BATCH "):
            self.batch_fault = sql[11:]
        elif sql.startswith("TEST DISPLAY "):
            self.display = sql[13:]
        elif sql == "SELECT code, deposit_percent FROM test_c_payment_term WHERE rowid = 7 AND code = 'CUSTOM_DEP'":
            fault = getattr(self, "display", "row")
            if fault == "failed":
                return 1142
            return ("code", "deposit_percent"), ("CUSTOM_DEP", "27.5") if fault == "row" else None
        elif sql == "SELECT DATABASE() AS msm_schema":
            fault = getattr(self, "display", "")
            if fault == "probe-error":
                return 1142
            if fault == "probe-empty":
                return ("msm_schema",), None
            if fault == "probe-missing":
                return ("other_column",), (self.schema,)
            return ("msm_schema",), ({"probe-null": None, "probe-empty-schema": ""}.get(fault, self.schema),)
        elif sql == "TEST SCHEMA MISMATCH":
            self.schema = "other"
        elif sql in ("TEST MARIA", "TEST CHAIN", "TEST RELEASE", "TEST FOREIGN", "TEST LOSE ACK"):
            self.mode = "mariadb" if sql == "TEST MARIA" else self.mode
            self.completion = {"TEST CHAIN": 1, "TEST RELEASE": 2}.get(sql, self.completion)
            self.active = sql == "TEST FOREIGN"
            self.lose_ack = sql == "TEST LOSE ACK"
        elif sql == "SELECT VERSION() AS version, @@version_comment AS version_comment, CONNECTION_ID() AS connection_id":
            mysql = self.mode == "mysql"
            version = "8.4.13" if mysql else "10.11.19-MariaDB"
            version = {"mysql-old": "8.0.44", "maria-old": "10.6.5-MariaDB", "maria": "5.5.5-10.11.19-MariaDB"}.get(self.check_mode, version)
            comment = "MySQL Community Server - GPL" if mysql else "Debian"
            if self.check_mode == "unknown-family":
                comment = "private synthetic fork"
            return ("version", "version_comment", "connection_id"), (version, comment, self.thread)
        elif sql.startswith("SELECT CONNECTION_ID() AS cid, DATABASE() AS msm_schema, @@autocommit AS ac"):
            ac = 0 if self.check_mode == "autocommit" else 1
            if self.mode == "mariadb":
                assert sql.endswith(", @@in_transaction AS active")
                active = {"maria-active": 1, "maria-unavailable": None}.get(self.check_mode, 0)
                return ("cid", "msm_schema", "ac", "active"), (self.thread, self.schema, ac, active)
            assert sql.endswith(", @@performance_schema AS ps, @@session.transaction_isolation AS isolation")
            ps = 0 if self.check_mode in ("off", "neither") else 1
            isolation = "READ-COMMITTED" if self.check_mode in ("non-rr", "non-rr-denied", "active") else "REPEATABLE-READ"
            return ("cid", "msm_schema", "ac", "ps", "isolation"), (self.thread, self.schema, ac, ps, isolation)
        elif sql == "SELECT CONNECTION_ID() AS cid, @@SESSION.autocommit AS ac, @@SESSION.completion_type AS completion":
            return ("cid", "ac", "completion"), (self.thread, 1, self.completion)
        elif sql == "SELECT @@SESSION.completion_type AS completion":
            return ("completion",), (self.completion,)
        elif sql in ("SET TRANSACTION ISOLATION LEVEL REPEATABLE READ", "SELECT test_delegate"):
            if sql.startswith("SET") and self.active:
                return 1568
        elif sql == "BEGIN":
            self.active = True
            self.event += 1
            self.state = "ACTIVE"
            self.save = self.release = 0
        elif sql in ("COMMIT", "ROLLBACK"):
            self.active = False
            self.state = "COMMITTED" if sql == "COMMIT" else "ROLLED BACK"
            if getattr(self, "lose_ack", False):
                return 2006
        elif sql == "SELECT @@autocommit AS enabled":
            return ("enabled",), (1,)
        elif sql == "SELECT value AS value FROM llx_const WHERE name = 'MEMBERSUBSCRIPTIONMASSACTION_TRANSACTION_PROFILE' AND entity = 1":
            if self.check_mode == "unreadable-profile":
                return 1142
            return ("value",), (self.profile,) if self.profile is not None else None
        elif sql == "SELECT value AS value FROM llx_const WHERE name = 'MEMBERSUBSCRIPTIONMASSACTION_TRANSACTION_PROFILE' AND entity = 2":
            return ("value",), None
        elif sql.startswith("SELECT DATABASE() AS msm_schema, @@autocommit AS enabled"):
            expected = "SELECT DATABASE() AS msm_schema, @@autocommit AS enabled"
            if self.mode == "mariadb":
                assert sql == expected + ", @@in_transaction AS active"
                return ("msm_schema", "enabled", "active"), (self.schema, 1, int(self.active))
            assert sql == expected
            return ("msm_schema", "enabled"), (self.schema, int(self.batch_fault != "AUTOCOMMIT"))
        elif sql.startswith("SELECT entity, value AS value, DATABASE() AS msm_schema FROM llx_const"):
            match = re.fullmatch(
                r"SELECT entity, value AS value, DATABASE\(\) AS msm_schema FROM llx_const "
                r"WHERE name = 'MEMBERSUBSCRIPTIONMASSACTION_(MAX_MEMBERS_PER_BATCH|REPLACE_CORE_MASSACTION)' AND entity = ([0-9]+)", sql)
            assert match
            rows = self.batch if match[1] == "MAX_MEMBERS_PER_BATCH" else self.replacement
            entity = int(match[2])
            if self.batch_fault == "READBACK":
                return 1142
            seen = {"VALUE": "999", "NONCANONICAL": "00077"}.get(self.batch_fault, rows.get(entity))
            if self.batch_fault == "ENTITY":
                entity = 0
            return ("entity", "value", "msm_schema"), (entity, seen, self.schema) if seen is not None else None
        elif sql.endswith(", tms = tms"):
            match = re.fullmatch(
                r"INSERT INTO llx_const\(name,value,type,visible,note,entity\) VALUES "
                r"\('MEMBERSUBSCRIPTIONMASSACTION_(MAX_MEMBERS_PER_BATCH|REPLACE_CORE_MASSACTION)','([0-9]+)', 'chaine', 0, "
                r"'([^']+)', ([1-9][0-9]*)\) ON DUPLICATE KEY UPDATE value = '\2', tms = tms", sql)
            assert match
            if match[1] == "MAX_MEMBERS_PER_BATCH":
                assert match[3] == "Maximum members per batch" and re.fullmatch(r"[1-9][0-9]*", match[2]) and int(match[2]) <= 1000
                rows = self.batch
            else:
                assert match[3] == "Replace standard subscription mass action" and match[2] in ("0", "1")
                rows = self.replacement
            if self.batch_fault == "WRITE":
                return 1142
            entity, value = int(match[4]), match[2]
            self.batch_affected = 0 if rows.get(entity) == value else 2 if entity in rows else 1
            rows[entity] = value
        elif sql.startswith("INSERT INTO llx_const"):
            match = re.fullmatch(
                r"INSERT INTO llx_const\(name,value,type,visible,note,entity\) VALUES "
                r"\('MEMBERSUBSCRIPTIONMASSACTION_TRANSACTION_PROFILE','([^']+)', 'chaine', 0, "
                r"'Transaction profile and revision', 1\)", sql)
            assert match and self.profile is None
            raw_profile = match.group(1).replace(chr(92) + '"', '"')
            profile = json.loads(raw_profile)
            assert profile["family"] == self.mode and profile["version"] == 1
            assert profile["profile"] in {"CoreGuarded", "EnhancedMySQL", "MariaDBSnapshot"}
            assert re.fullmatch("[0-9a-f]{32}", profile["nonce"])
            self.profile = raw_profile
        elif sql == "SELECT @@in_transaction AS active":
            return ("active",), (int(self.active),)
        elif sql == "SELECT CONNECTION_ID() AS cid, PS_CURRENT_THREAD_ID() AS tid, @@server_uuid AS uuid, @@autocommit AS ac, @@performance_schema AS ps":
            cid = self.thread + 1 if self.check_mode == "sample-cid" else self.thread
            ac = 0 if self.check_mode == "sample-ac" else 1
            return ("cid", "tid", "uuid", "ac", "ps"), (cid, 81, "synthetic", ac, 1)
        elif sql == ("SELECT THREAD_ID, EVENT_ID, STATE, END_EVENT_ID, NUMBER_OF_SAVEPOINTS, NUMBER_OF_RELEASE_SAVEPOINT, "
                     "ISOLATION_LEVEL FROM performance_schema.events_transactions_current WHERE THREAD_ID = PS_CURRENT_THREAD_ID()"):
            if self.check_mode in ("denied", "non-rr-denied"):
                return 1142
            tid = 82 if self.check_mode == "wrong-event" else 81
            isolation = None if self.check_mode in ("bad-event", "active") else "REPEATABLE READ"
            state = "ACTIVE" if self.check_mode == "active" else self.state
            ended = None if self.active or state == "ACTIVE" else self.event + 1
            return ("THREAD_ID", "EVENT_ID", "STATE", "END_EVENT_ID", "NUMBER_OF_SAVEPOINTS", "NUMBER_OF_RELEASE_SAVEPOINT",
                    "ISOLATION_LEVEL"), (tid, self.event, state, ended, self.save, self.release, isolation) if state else None
        elif re.fullmatch(r"SELECT ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE\(\) AND TABLE_NAME = '(llx_adherent|llx_adherent_type|llx_subscription|llx_const|test_[a-z_]+)'", sql):
            if self.check_mode == "engine-unavailable":
                return ("engine",), None
            return ("engine",), ("MyISAM" if self.batch_fault == "ENGINE" or self.check_mode == "engine-invalid" else "InnoDB",)
        elif sql in ("SELECT rowid FROM llx_adherent ORDER BY rowid LIMIT 1", "SELECT rowid FROM test_adherent ORDER BY rowid LIMIT 1"):
            self.event += 1
            self.state = "COMMITTED"
            return ("rowid",), (1,)
        elif sql == "SAVEPOINT":
            self.save += 1
        elif sql == "RELEASE SAVEPOINT":
            self.release += 1
        else:
            raise AssertionError("Unexpected synthetic SQL: " + sql)
        return None


class Server(socketserver.ThreadingUnixStreamServer):
    daemon_threads = True


if __name__ == "__main__":
    with tempfile.TemporaryDirectory(prefix="msm-wire-") as tmp:
        socket = str(Path(tmp) / "fixture.sock")
        (Path(tmp) / "main.inc.php").touch()  # Inert setup-controller bootstrap for this fixture.
        with Server(socket, Peer) as server:
            server.counter = 50
            server.lock = threading.Lock()
            server.log = Path(tmp) / "queries.log"
            threading.Thread(target=server.serve_forever, daemon=True).start()
            sys.exit(subprocess.run(sys.argv[1:], timeout=60, env={
                **os.environ, "MSM_WIRE_SOCKET": socket, "MSM_WIRE_LOG": str(server.log)
            }).returncode)
