// ESLint (TypeScript) – konfigurace @nette/eslint-plugin
import nette from '@nette/eslint-plugin/typescript';
import { defineConfig } from 'eslint/config';

export default defineConfig([
	{
		files: ['assets/**/*.ts'],
		extends: [nette.configs.recommended],
	},
	{ ignores: ['www/build/**', 'vendor/**', 'node_modules/**', 'tests/**'] },
]);
