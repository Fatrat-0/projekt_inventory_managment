import { ZxcvbnFactory } from '@zxcvbn-ts/core';
import { dictionary, adjacencyGraphs } from '@zxcvbn-ts/language-common';
import { dictionary as english } from '@zxcvbn-ts/language-en';

const estimator = new ZxcvbnFactory({ dictionary: { ...dictionary, ...english }, graphs: adjacencyGraphs, maxLength: 200 });
export function estimatePassword(value) {
    const characters = Array.from(value);
    const result = estimator.check(characters.slice(0, 100).join(''));
    return { score: result.score, partial: characters.length > 100 };
}
