import { test, expect } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

/**
 * F8.2 — the CodeIgniter 3 retirement.
 *
 * The tree was deleted on 2026-12-26 (`git tag ci3-last-tree` is the commit just
 * before it, and the rollback). What is left to assert is that nothing came
 * back: no CI3 entry point beside `symfony/`, no legacy mount wired into the
 * stack, no route map that still hands screens to the old app.
 *
 * The soak itself — two weeks of trading with no rollback — is a fact about
 * time, not about code, and stays a fixme until somebody can honestly tick it.
 */
const REPO = path.resolve(__dirname, '../../..');

test.describe('F8.2 CodeIgniter 3 retirement', () => {
  test('the CI3 tree is gone and nothing points at it', async () => {
    for (const gone of [
      'application',
      'system',
      'index.php',
      'print_invoice.php',
      'sw.js',
      'manifest.json',
      'manifest-app.json',
    ]) {
      expect(fs.existsSync(path.join(REPO, gone)), `${gone} must not be back`).toBe(false);
    }

    // The route map that used to hand screens to CI3 is retired, and so is the
    // controller that redirected to it.
    expect(fs.existsSync(path.join(REPO, 'symfony/config/parity.yml'))).toBe(false);
    expect(
      fs.existsSync(path.join(REPO, 'symfony/src/Controller/LegacyFallbackController.php')),
    ).toBe(false);

    // Nothing in the stack still names the old application.
    const wired = ['docker-compose.yml', '.env.example', 'symfony/config/services.yaml'].filter(
      (file) => {
        const full = path.join(REPO, file);
        if (!fs.existsSync(full)) {
          return false;
        }
        const text = fs.readFileSync(full, 'utf8');
        return /SP_LEGACY_ROOT|SP_LEGACY_URL|:8090/.test(text);
      },
    );

    expect(wired, `still wired: ${wired.join(', ')}`).toEqual([]);
  });

  test.fixme('two weeks pass with no rollback', async () => {
    // A calendar fact, not a code fact: tick it after two weeks of trading with
    // no rollback. `app:retire:check` reads it from the adoption record.
  });
});
