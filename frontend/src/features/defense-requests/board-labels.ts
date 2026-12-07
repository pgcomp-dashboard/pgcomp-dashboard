export const labels = { masters_defense: 'Defesa de mestrado', doctoral_defense: 'Defesa de doutorado',
  masters_qualification: 'Qualificação de mestrado', doctoral_qualification: 'Qualificação de doutorado' };
export type Kind = keyof typeof labels;
export const formatDay = (date: string) => date.slice(0,10).split('-').reverse().join('/');
