import { defineConfig } from 'astro/config';
import starlight from '@astrojs/starlight';

export default defineConfig({
	site: 'https://ozzyczech.github.io',
	base: '/potrans',
	integrations: [
		starlight({
			title: 'Potrans',
			description: 'Command line tool for automatic translation of Gettext PO files',
			social: [{ icon: 'github', label: 'GitHub', href: 'https://github.com/OzzyCzech/potrans' }],
			editLink: { baseUrl: 'https://github.com/OzzyCzech/potrans/edit/main/docs/' },
			customCss: ['./src/styles/custom.css'],
			sidebar: [
				{ slug: 'index' },
				{ slug: 'usage' },
				{ label: 'Services', items: ['deepl', 'google', 'azure', 'llm'] },
				{ slug: 'custom-translator' },
			],
		}),
	],
});
