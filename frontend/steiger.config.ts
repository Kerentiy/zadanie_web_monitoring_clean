import { defineConfig } from 'steiger';
import fsd from '@feature-sliced/steiger-plugin';

export default defineConfig([
  ...fsd.configs.recommended,
  {
    ignores: ['**/*.css', '**/main.tsx'],
  },
  {
    files: ['./src/features/**'],
    rules: {
      // Single-purpose actions are kept separate even when a screen is their only consumer.
      'fsd/insignificant-slice': 'off',
    },
  },
]);
