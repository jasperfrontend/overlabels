import { describe, expect, it } from 'vitest';

import { useConditionalTemplates } from '@/composables/useConditionalTemplates';

const { parseCondition, processTemplate } = useConditionalTemplates();

// A pipe on the left of a condition (#349). Mirrors the PHP cases in
// tests/Feature/BotCommandConditionalsTest.php so both engines stay in step.
describe('a pipe on the key of a condition', () => {
  const pass = '[[[if:who|login = overlabels]]]me[[[elseif:who]]]other[[[else]]]none[[[endif]]]';

  it('parses the pipe apart from the key', () => {
    expect(parseCondition('bot:args.0|login = overlabels')).toEqual({
      variable: 'bot:args.0',
      pipe: 'login',
      operator: '==',
      value: 'overlabels',
      isBoolean: false,
    });
    expect(parseCondition('c:flag|lowercase')).toEqual({ variable: 'c:flag', pipe: 'lowercase', isBoolean: true });
    expect(parseCondition('c:flag')).toEqual({ variable: 'c:flag', pipe: undefined, isBoolean: true });
  });

  it.each(['overlabels', '@overlabels', 'Overlabels', '@OverLabels'])('formats %s before comparing', (who) => {
    expect(processTemplate(pass, { who })).toBe('me');
  });

  it('leaves the other branches alone', () => {
    expect(processTemplate(pass, { who: 'jasper' })).toBe('other');
    expect(processTemplate(pass, {})).toBe('none');
  });

  it('keeps the right-hand side a literal', () => {
    const t = '[[[if:who = overlabels|login]]]yes[[[else]]]no[[[endif]]]';
    expect(processTemplate(t, { who: 'overlabels|login' })).toBe('yes');
    expect(processTemplate(t, { who: 'overlabels' })).toBe('no');
  });

  it('compares a piped number numerically', () => {
    expect(processTemplate('[[[if:score|round = 3]]]three[[[else]]]not[[[endif]]]', { score: 3.4 })).toBe('three');
    expect(processTemplate('[[[if:score|round > 3]]]more[[[else]]]not more[[[endif]]]', { score: 3.4 })).toBe('not more');
  });

  it('leaves an absent value absent', () => {
    expect(processTemplate('[[[if:nope|round]]]set[[[else]]]unset[[[endif]]]', {})).toBe('unset');
    expect(processTemplate('[[[if:nope|mention]]]set[[[else]]]unset[[[endif]]]', { nope: '' })).toBe('unset');
  });
});
