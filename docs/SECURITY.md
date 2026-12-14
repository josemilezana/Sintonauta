# Security maintenance

For a private report, follow the [security policy](../SECURITY.md).

## Before a release

From a clean source tree without runtime data, run these offline checks.

```sh
python3 -B tools/auditar.py
python3 -B tools/dependencias.py
python3 -B tools/tablas.py
```

The first command verifies the inventory and screens for common private artifacts. The others compare dependency, license and table hashes. Also check the release digest against a trusted source and review upstream notices. Local checks cannot discover newly published advisories.

Review [PHPMailer](https://github.com/PHPMailer/PHPMailer/security/advisories) and [hls.js](https://github.com/video-dev/hls.js/security/advisories) periodically. With GitHub CLI, `python3 -B tools/dependencias.py --consultar` queries upstream releases without installing them. Package scanners may miss vendored code.

When updating mail libraries, verify source, retain credits, keep the classes replaceable and test both SMTP modes with fictional accounts. Preserve encryption and certificate validation. Check invitations, codes and recovery. For HLS changes, test live playback and reconnection.

## Repository review

- Review tracked files, branches, tags, issues, attachments, Actions, wiki and earlier releases. Keep operator-specific packages and backups private.
- Maintain an active contact route through Issues. Check notifications and arrange a confidential channel before requesting additional information. Keep personal information out of public discussions.
- Review available dependency alerts, private vulnerability reporting, secret scanning and push protection in repository settings. Check the reporting button. Dependency alerts involve analysis by GitHub. No workflow or automatic dependency update is required to run Sintonauta.
- Revoke and replace exposed credentials before cleaning up references. Review collaborators and protect the main branch against deletion and forced updates. Plan workflow changes before imposing mandatory reviews or checks.
- Before admitting users, verify access controls on the live server, source availability, operator notices and backups. Test rollback privately.

The commands above do not change visibility, permissions, repository settings or billing.

[Repository visibility](https://docs.github.com/en/repositories/managing-your-repositorys-settings-and-features/managing-repository-settings/setting-repository-visibility) · [Private reports](https://docs.github.com/en/code-security/how-tos/report-and-fix-vulnerabilities/report-privately)
