#!/usr/bin/env python3
"""Offline qualification of the production release workflow helper."""
# Copyright (C) 2026 iLLixM
# SPDX-License-Identifier: GPL-3.0-or-later

import copy
import importlib.util
import io
import json
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import patch
from urllib.error import HTTPError
from urllib.parse import parse_qs, unquote, urlsplit

ROOT = Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location("release_workflow", ROOT / "tools/release.py")
release = importlib.util.module_from_spec(spec)
sys.modules[spec.name] = release
spec.loader.exec_module(release)

CI = {"id": 41, "attempt": 2}
PREPARATION = {"id": 99, "attempt": 1}
RELEASE_ID = 88
OTHER = "b" * 40
REF = f"{release.WEB}/issues/77"


class Remote(release.GitHub):
    def __init__(self, source, names):
        self.source = source
        self.main = source
        self.jobs = [self.job(name, index, CI) for index, name in enumerate(names, 1)]
        self.runs = [self.run(CI, release.CI, 10, "push", 11)]
        self.preparation_job = self.job("Prepare and verify draft", 50, PREPARATION)
        self.releases = []
        self.tags = {}
        self.uploads = {}
        self.posts = []
        self.failure = None

    def run(self, reference, path, workflow, event, number):
        repository = {"full_name": release.REPOSITORY}
        return dict(id=reference["id"], run_attempt=reference["attempt"], path=path, workflow_id=workflow,
                    event=event, head_branch="main", head_sha=self.source, repository=repository,
                    head_repository=repository, run_number=number, status="completed", conclusion="success")

    def job(self, name, number, reference):
        return dict(id=number, name=name, run_id=reference["id"], run_attempt=reference["attempt"],
                    head_sha=self.source, status="completed", conclusion="success")

    @staticmethod
    def page(rows, url, key=None):
        page_number = int(parse_qs(url.query)["page"][0])
        result = rows[(page_number - 1) * 100:page_number * 100]
        return {"total_count": len(rows), key: result} if key else result

    def request(self, path, *, data=None, upload=False, binary_size=None, allow_missing=False):
        url = urlsplit(path)
        endpoint = url.path
        if data is not None:
            self.posts.append((endpoint, data))
            if endpoint == "/releases":
                created = dict(data, id=RELEASE_ID, published_at=None,
                               html_url=f"{release.WEB}/releases/tag/untagged-test")
                self.releases.append(created)
                if self.failure == "create response lost":
                    raise OSError("response lost")
                return copy.deepcopy(created)
            if self.failure == "upload":
                raise ValueError("upload failed")
            self.assert_upload(upload, endpoint)
            name, = parse_qs(url.query)["name"]
            asset = dict(name=name, id=len(self.uploads) + 1, state="uploaded", size=len(data))
            self.uploads[asset["id"]] = (asset, data)
            return copy.deepcopy(asset)
        if endpoint == "/git/ref/heads/main":
            return dict(ref=release.MAIN, object=dict(type="commit", sha=self.main))
        if endpoint.startswith("/git/ref/tags/"):
            name = unquote(endpoint.rsplit("/", 1)[1])
            if name in self.tags:
                return dict(ref=f"refs/tags/{name}", object=dict(type="commit", sha=self.tags[name]))
            if allow_missing:
                return None
            raise ValueError("tag not found")
        if endpoint == "/actions/workflows/ci.yml":
            return {"id": 10, "path": release.CI}
        if endpoint == "/actions/workflows/release.yml":
            return {"id": 20, "path": release.WORKFLOW}
        if endpoint == "/actions/workflows/10/runs":
            return self.page(self.runs, url, "workflow_runs")
        if endpoint in (f"/actions/runs/{CI['id']}", f"/actions/runs/{CI['id']}/attempts/{CI['attempt']}"):
            return copy.deepcopy(self.runs[0])
        if endpoint == f"/actions/runs/{CI['id']}/attempts/{CI['attempt']}/jobs":
            return self.page(self.jobs, url, "jobs")
        if endpoint == f"/actions/runs/{PREPARATION['id']}/attempts/{PREPARATION['attempt']}":
            return self.run(PREPARATION, release.WORKFLOW, 20, "workflow_dispatch", 34)
        if endpoint == f"/actions/runs/{PREPARATION['id']}/attempts/{PREPARATION['attempt']}/jobs":
            return self.page([self.preparation_job], url, "jobs")
        if endpoint == "/releases":
            return self.page(self.releases, url)
        if endpoint == f"/releases/{RELEASE_ID}":
            return copy.deepcopy(self.releases[0])
        if endpoint == f"/releases/{RELEASE_ID}/assets":
            return self.page([asset for asset, _ in self.uploads.values()], url)
        if endpoint.startswith("/releases/assets/"):
            if self.failure == "download":
                raise OSError("download failed")
            item = self.uploads[int(endpoint.rsplit("/", 1)[1])][1]
            return b"X" + item[1:] if self.failure == "bytes altered" else item
        raise AssertionError(path)

    @staticmethod
    def assert_upload(upload, endpoint):
        assert upload and endpoint == f"/releases/{RELEASE_ID}/assets"


class ReleaseTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.test_dir = tempfile.TemporaryDirectory()
        cls.fixture = Path(cls.test_dir.name) / "repo"
        subprocess.run(["git", "clone", "-q", "--shared", "--no-tags", str(ROOT), str(cls.fixture)], check=True)
        cls.root_override = patch.object(release.builder, "ROOT", cls.fixture)
        cls.root_override.start()
        # The production builder subprocess should also read from the isolated Git fixture.
        fixture_builder = cls.fixture / "tools/build-release.py"
        shutil.copyfile(ROOT / "tools/build-release.py", fixture_builder)
        cls.builder_override = patch.object(release, "BUILDER", fixture_builder)
        cls.builder_override.start()
        cls.addClassCleanup(cls.test_dir.cleanup)
        cls.addClassCleanup(cls.root_override.stop)
        cls.addClassCleanup(cls.builder_override.stop)
        cls.dev_source = cls.commit()
        cls.set_version("0.1.1", "0.1.1")
        cls.stable = cls.commit()
        cls.set_version("0.2.0-beta", "0.2.0-beta")
        cls.beta = cls.commit()
        cls.set_version("0.2.1", "0.2.0-beta")
        cls.mismatched = cls.commit()
        cls.release = release.Selection("0.1.1", cls.stable, "standard", "", False)
        cls.tree = release.source_tree(cls.release)
        with tempfile.TemporaryDirectory() as temp:
            cls.files, cls.report = release.build_package(cls.release, cls.tree, Path(temp) / "package")
        cls.names = release.expected_jobs(cls.stable)

    @classmethod
    def commit(cls):
        git = ["git", "-C", str(cls.fixture)]
        subprocess.run([*git, "add", "-u"], check=True)
        subprocess.run([*git, "-c", "user.name=Test Fixture", "-c", "user.email=test@example.invalid",
                        "commit", "-qm", "Release test fixture", "--allow-empty"], check=True)
        return subprocess.check_output([*git, "rev-parse", "HEAD"], text=True).strip()

    @classmethod
    def set_version(cls, descriptor_version, composer_version):
        descriptor = cls.fixture / release.builder.DESCRIPTOR
        changed, count = re.subn(r"(->version\s*=\s*')[^']+", rf"\g<1>{descriptor_version}", descriptor.read_text())
        assert count == 1
        descriptor.write_text(changed)
        path = cls.fixture / "composer.json"
        composer = json.loads(path.read_text())
        composer["version"] = composer_version
        path.write_text(json.dumps(composer))
        changelog = cls.fixture / "CHANGELOG.md"
        changelog.write_text(f"# Changelog\n\n## {descriptor_version}\n\n- Test fixture release notes.\n")

    def setUp(self):
        self.api = Remote(self.stable, self.names)
        self.identity = {"package": self.report, "ci": CI}

    def test_dispatch_identity(self):
        env = {"GITHUB_EVENT_NAME": "workflow_dispatch", "GITHUB_REF": release.MAIN,
               "GITHUB_SHA": self.mismatched, "GITHUB_WORKFLOW_SHA": self.mismatched,
               "GITHUB_REPOSITORY": release.REPOSITORY}
        event = {"ref": "main", "repository": {"full_name": release.REPOSITORY, "default_branch": "main"}, "inputs": {
            "version": "0.2.1", "source_commit": self.mismatched, "procedure": "standard", "dry_run": "true"}}
        release.repository_event(event, env)
        self.assertEqual(release.dispatch(event, env).source, self.mismatched)
        for bad in ({"GITHUB_REF": "refs/heads/topic"}, {"GITHUB_EVENT_NAME": "pull_request"},
                    {"GITHUB_SHA": OTHER}, {"GITHUB_WORKFLOW_SHA": OTHER}):
            with self.subTest(bad=bad), self.assertRaises(ValueError):
                release.dispatch(event, {**env, **bad})
        with self.assertRaises(ValueError):
            release.repository_event(event, {**env, "GITHUB_REPOSITORY": "fork/example"})
        self.api.main = OTHER
        with self.assertRaisesRegex(ValueError, "Remote main"):
            release.main_source(self.api, self.stable)

    def test_version_and_mode(self):
        self.assertFalse(self.release.prerelease)
        beta = release.Selection("0.2.0-beta", self.beta, "extended", REF, False)
        self.assertTrue(beta.prerelease)
        self.assertTrue(release.source_tree(beta))
        with self.assertRaisesRegex(ValueError, "versions must match"):
            release.source_tree(release.Selection("0.2.1", self.mismatched, "standard", "", False))
        for args in (("v0.1.1", self.stable, "standard", ""),
                     ("0.2.0-01", self.stable, "standard", ""),
                     ("0.1.1-dev", self.stable, "standard", ""),
                     ("0.1.1", "--help", "standard", ""),
                     ("0.1.1", self.stable, "skip", ""),
                     ("0.1.1", self.stable, "extended", ""),
                     ("0.1.1", self.stable, "extended", REF + "\n::warning::injected")):
            with self.subTest(args=args), self.assertRaises(ValueError):
                release.Selection(*args, False)

    def test_dry_run_reproducibility(self):
        dev = release.Selection("0.1.1-dev", self.dev_source, "standard", "", True)
        api = Remote(self.dev_source, self.names)
        with tempfile.TemporaryDirectory() as temp:
            output = Path(temp) / "assets"
            verified = release.validate(api, dev, output)
            self.assertEqual(verified["package"]["version"], dev.version)
            self.assertEqual(set(release.load_assets(output)), set(release.expected_assets(dev.version)))
            with self.assertRaisesRegex(ValueError, "Dry-run"):
                release.prepare(api, dev, release.load_assets(output), verified, PREPARATION)
        self.assertEqual(api.posts, [])

    def test_ci_identity_and_completed_latest_attempt(self):
        self.assertEqual(release.verify_ci(self.api, self.stable), CI)
        variants = (("workflow_id", 20), ("path", release.WORKFLOW), ("head_branch", "topic"),
                    ("head_sha", OTHER), ("event", "pull_request"), ("status", "in_progress"),
                    ("conclusion", "cancelled"), ("conclusion", "skipped"))
        for key, wrong in variants:
            with self.subTest(key=key, wrong=wrong), self.assertRaises(ValueError):
                api = Remote(self.stable, self.names)
                api.runs[0][key] = wrong
                release.verify_ci(api, self.stable)
        self.api.runs.append({**self.api.runs[0], "id": 42, "run_number": 12, "conclusion": "failure"})
        with self.assertRaisesRegex(ValueError, "did not succeed"):
            release.verify_ci(self.api, self.stable)
        self.api.runs.pop()
        self.api.runs[0]["run_attempt"] = 3
        self.api.runs[0]["conclusion"] = "failure"
        with self.assertRaisesRegex(ValueError, "did not succeed"):
            release.verify_ci(self.api, self.stable)
        self.api.runs.clear()
        with self.assertRaisesRegex(ValueError, "No exact-source"):
            release.verify_ci(self.api, self.stable)

    def test_ci_rejects_failed_or_incomplete_matrix_for_both_modes(self):
        self.api.jobs[-1]["conclusion"] = "failure"
        with self.assertRaisesRegex(ValueError, "did not succeed"):
            release.verify_ci(self.api, self.stable)
        for procedure, reference in (("standard", ""), ("extended", REF)):
            api = Remote(self.stable, self.names)
            api.jobs.pop()
            selection = release.Selection("0.1.1", self.stable, procedure, reference, False)
            with self.subTest(procedure=procedure), self.assertRaisesRegex(ValueError, "Incomplete"):
                release.prepare(api, selection, self.files, self.identity, PREPARATION)
            self.assertEqual(api.posts, [])

    def test_api_pagination_and_fail_closed(self):
        self.api.releases = [{"id": index, "tag_name": f"old-{index}", "draft": False} for index in range(1, 101)]
        self.api.releases.append({"id": 101, "tag_name": "0.1.1", "draft": True})
        with self.assertRaisesRegex(ValueError, "already exists"):
            release.no_collision(self.api, self.release)
        self.api.releases[100]["id"] = 1
        with self.assertRaisesRegex(ValueError, "Ambiguous"):
            release.no_collision(self.api, self.release)

        class Response(io.BytesIO):
            status = 200

        api = release.GitHub("mock-token")
        with patch.object(api.opener, "open", return_value=Response(b"null")), self.assertRaises(ValueError):
            api.request("/git/ref/tags/missing", allow_missing=True)
        with patch.object(api.opener, "open", return_value=Response(b'{"id":1,"id":2}')), self.assertRaises(ValueError):
            api.request("/releases/1")
        for status in (403, 429, 500):
            error = HTTPError("https://api.github.com", status, "fixture", {}, None)
            with self.subTest(status=status), patch.object(api.opener, "open", side_effect=error) as request:
                with self.assertRaisesRegex(ValueError, f"HTTP {status}"):
                    api.request("/releases", data={"draft": True})
                self.assertEqual(request.call_count, 1)

        redirect = HTTPError("https://api.github.com", 302, "fixture",
                             {"Location": "https://release-assets.githubusercontent.com/signed"}, None)
        with patch.object(api.opener, "open", side_effect=[redirect, Response(b"pdf")]) as request:
            self.assertEqual(api.request("/releases/assets/1", binary_size=3), b"pdf")
            sent = request.call_args_list
            self.assertTrue(sent[0].args[0].has_header("Authorization"))
            self.assertFalse(sent[1].args[0].has_header("Authorization"))

    def test_transfer_rejects_checksum_files_and_report(self):
        bad_inputs = [
            ({**self.files, "SHA256SUMS": b"bad"}, self.identity, "checksum"),
            ({**self.files, "unexpected.py": b"pass"}, self.identity, "file set"),
            (self.files, {**self.identity, "package": {**self.report, "files": 34_001}}, "build identity"),
            ({**self.files, self.report["zip"]: self.files[self.report["zip"]] + b"changed"}, self.identity,
             "build identity"),
        ]
        for files, identity, reason in bad_inputs:
            with self.subTest(reason=reason), self.assertRaisesRegex(ValueError, reason):
                release.prepare(self.api, self.release, files, identity, PREPARATION)
        self.assertEqual(self.api.posts, [])
        fake = {**self.report, "status": "PASS", "output_dir": "bad"}
        with patch.object(release.subprocess, "check_output", return_value=json.dumps(fake)), self.assertRaisesRegex(
            ValueError, "Invalid builder report"
        ):
            release.build_package(self.release, self.tree, self.fixture / "absent")

    def test_collision_and_main_drift_precede_mutation(self):
        for draft in (True, False):
            self.api.releases = [{"id": RELEASE_ID, "tag_name": self.release.version, "draft": draft}]
            with self.assertRaisesRegex(ValueError, "already exists"):
                release.prepare(self.api, self.release, self.files, self.identity, PREPARATION)
        self.api.releases.clear()
        self.api.tags["v" + self.release.version] = self.stable
        with self.assertRaisesRegex(ValueError, "tag already exists"):
            release.prepare(self.api, self.release, self.files, self.identity, PREPARATION)
        self.api.tags.clear()
        self.api.main = OTHER
        with self.assertRaisesRegex(ValueError, "Remote main"):
            release.prepare(self.api, self.release, self.files, self.identity, PREPARATION)
        self.assertEqual(self.api.posts, [])

    def test_verified_draft(self):
        identifier, url = release.prepare(self.api, self.release, self.files, self.identity, PREPARATION)
        self.assertEqual(identifier, RELEASE_ID)
        self.assertTrue(url.endswith("/untagged-test"))
        create = self.api.posts[0][1]
        self.assertIs(create["draft"], True)
        self.assertIs(create["prerelease"], False)
        self.assertEqual(create["target_commitish"], self.stable)
        self.assertEqual(create["tag_name"], "0.1.1")
        self.assertEqual(create["name"], "v0.1.1")
        self.assertEqual(create["make_latest"], "false")
        self.assertEqual(len(self.api.posts), 3)
        self.assertEqual({data["name"] for data, _ in self.api.uploads.values()}, set(self.files))
        self.assertEqual(self.api.tags, {})

    def test_prerelease_draft(self):
        selection = release.Selection("0.2.0-beta", self.beta, "extended", REF, False)
        api = Remote(self.beta, self.names)
        with tempfile.TemporaryDirectory() as temp:
            output = Path(temp) / "build"
            identity = release.validate(api, selection, output)
            release.prepare(api, selection, release.load_assets(output), identity, PREPARATION)
        self.assertIs(api.posts[0][1]["prerelease"], True)
        self.assertEqual(api.posts[0][1]["make_latest"], "false")

    def test_draft_failure_preserves_known_or_possible_partial_state(self):
        for failure, reason, posts in (("create response lost", "unknown", 1),
                                       ("upload", "ID/URL: 88", 2),
                                       ("download", "download failed", 3),
                                       ("bytes altered", "Downloaded release asset differs", 3)):
            api = Remote(self.stable, self.names)
            api.failure = failure
            with self.subTest(failure=failure), self.assertRaisesRegex(ValueError, reason):
                release.prepare(api, self.release, self.files, self.identity, PREPARATION)
            self.assertEqual(len(api.posts), posts)
            self.assertTrue(api.releases[0]["draft"])

        api = Remote(self.stable, self.names)
        original = api.request

        def colliding_tag(path, **kwargs):
            response = original(path, **kwargs)
            if path == "/releases" and kwargs.get("data"):
                api.tags[self.release.version] = OTHER
            return response

        with patch.object(api, "request", side_effect=colliding_tag), self.assertRaisesRegex(ValueError, "tag resolved"):
            release.prepare(api, self.release, self.files, self.identity, PREPARATION)

    def test_published_verification_and_read_only_failures(self):
        release.prepare(self.api, self.release, self.files, self.identity, PREPARATION)
        self.api.tags[self.release.version] = self.stable
        publication = self.api.releases[0]
        publication.update(draft=False, published_at="2027-01-01T00:00:00Z")
        event = {"action": "published", "release": {"id": RELEASE_ID, "tag_name": self.release.version}}
        env = {"GITHUB_EVENT_NAME": "release", "GITHUB_SHA": self.stable, "GITHUB_REF": "refs/tags/0.1.1"}
        self.api.posts.clear()
        report = release.verify_publication(self.api, event, env)
        self.assertEqual(report["zip_sha256"], self.report["zip_sha256"])
        self.api.tags[self.release.version] = OTHER
        with self.assertRaisesRegex(ValueError, "tag and prepared source"):
            release.verify_publication(self.api, event, env)
        self.api.tags[self.release.version] = self.stable
        saved = publication["body"]
        publication["body"] = saved.replace(self.report["zip_sha256"], "a" * 64)
        with self.assertRaisesRegex(ValueError, "reproduced package"):
            release.verify_publication(self.api, event, env)
        publication["body"] = saved
        self.api.preparation_job["conclusion"] = "skipped"
        with self.assertRaisesRegex(ValueError, "did not succeed"):
            release.verify_publication(self.api, event, env)
        self.api.preparation_job["conclusion"] = "success"
        self.api.failure = "bytes altered"
        with self.assertRaisesRegex(ValueError, "Downloaded"):
            release.verify_publication(self.api, event, env)
        self.api.uploads.popitem()
        with self.assertRaisesRegex(ValueError, "missing release assets"):
            release.verify_publication(self.api, event, env)
        self.assertEqual(self.api.posts, [])

    def test_workflow_write_surface(self):
        workflow = (ROOT / release.WORKFLOW).read_text()
        jobs = dict(re.findall(r"(?ms)^  (validate|draft|published):\n(.*?)(?=^  \w+:\n|\Z)", workflow))
        self.assertEqual(set(jobs), {"validate", "draft", "published"})
        self.assertEqual(workflow.count("contents: write"), 1)
        self.assertRegex(workflow, r"(?m)^permissions: \{\}$")
        self.assertRegex(workflow, r"(?m)^        default: true$")
        for name in ("validate", "published"):
            self.assertIn("contents: read\n      actions: read", jobs[name])
        self.assertIn("needs: validate", jobs["draft"])
        self.assertRegex(jobs["draft"], r"(?m)^    if: .*workflow_dispatch.*refs/heads/main.*inputs\.dry_run == false$")
        self.assertIn("cancel-in-progress: false", jobs["draft"])
        self.assertIn("digest-mismatch: error", jobs["draft"])
        self.assertNotIn("pull_request", workflow)
        self.assertNotIn("${{ inputs.", workflow)
        self.assertEqual(len(re.findall(r"uses: actions/[a-z-]+@[0-9a-f]{40} ", workflow)), 5)
        self.assertEqual(workflow.count("persist-credentials: false"), 3)
        commands = re.findall(r"(?m)^        run: (.+)$", jobs["draft"])
        self.assertEqual(commands, ['python3 tools/release.py draft "$RUNNER_TEMP/release-assets"'])
        self.assertIn("ref: ${{ github.sha }}", jobs["draft"])


if __name__ == "__main__":
    unittest.main()
