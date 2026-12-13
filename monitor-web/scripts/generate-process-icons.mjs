import { mkdirSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import iconifyLogos from '@iconify-json/logos/icons.json' with { type: 'json' };
import * as simpleIcons from 'simple-icons';

const output = resolve('public/process-icons');
mkdirSync(output, { recursive: true });

const simpleIcon = (title) =>
    Object.values(simpleIcons).find((icon) => icon?.title === title);

const definitions = [
    { file: 'microsoft-edge.svg', title: 'Microsoft Edge', iconify: 'microsoft-edge' },
    { file: 'google-chrome.svg', title: 'Google Chrome', simple: 'Google Chrome' },
    { file: 'firefox.svg', title: 'Firefox', simple: 'Firefox' },
    { file: 'zoom.svg', title: 'Zoom', simple: 'Zoom' },
    { file: 'microsoft-teams.svg', title: 'Microsoft Teams', iconify: 'microsoft-teams' },
    { file: 'visual-studio-code.svg', title: 'Visual Studio Code', iconify: 'visual-studio-code' },
];

for (const definition of definitions) {
    if (definition.simple) {
        const icon = simpleIcon(definition.simple);
        if (!icon) {
            console.warn(`No Simple Icon found for ${definition.title}`);
            continue;
        }

        writeFileSync(
            resolve(output, definition.file),
            `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" role="img" aria-label="${definition.title}"><path fill="#${icon.hex}" d="${icon.path}"/></svg>`,
        );
        continue;
    }

    const icon = iconifyLogos.icons[definition.iconify];
    if (!icon) {
        console.warn(`No Iconify logo found for ${definition.title}`);
        continue;
    }

    const width = icon.width ?? 24;
    const height = icon.height ?? 24;
    writeFileSync(
        resolve(output, definition.file),
        `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${width} ${height}" role="img" aria-label="${definition.title}">${icon.body}</svg>`,
    );
}
