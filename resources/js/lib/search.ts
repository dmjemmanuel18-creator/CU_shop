function normalize(value: string): string {
  return value
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, ' ')
    .trim();
}

function editDistance(left: string, right: string): number {
  const previous = Array.from({ length: right.length + 1 }, (_, index) => index);

  for (let leftIndex = 1; leftIndex <= left.length; leftIndex += 1) {
    let diagonal = previous[0];
    previous[0] = leftIndex;

    for (let rightIndex = 1; rightIndex <= right.length; rightIndex += 1) {
      const above = previous[rightIndex];
      previous[rightIndex] = Math.min(
        previous[rightIndex] + 1,
        previous[rightIndex - 1] + 1,
        diagonal + (left[leftIndex - 1] === right[rightIndex - 1] ? 0 : 1),
      );
      diagonal = above;
    }
  }

  return previous[right.length];
}

function wordScore(queryWord: string, textWord: string): number {
  if (queryWord === textWord) return 40;

  const shortestLength = Math.min(queryWord.length, textWord.length);
  if (shortestLength >= 3 && (queryWord.startsWith(textWord) || textWord.startsWith(queryWord))) {
    return Math.max(20, 30 - Math.abs(queryWord.length - textWord.length));
  }

  const longestLength = Math.max(queryWord.length, textWord.length);
  if (longestLength < 3) return 0;

  const distance = editDistance(queryWord, textWord);
  const maxDistance = Math.max(1, Math.min(3, Math.floor(longestLength / 4)));
  return distance <= maxDistance ? 16 - distance * 2 : 0;
}

export function searchScore(query: string, fields: Array<string | null | undefined>): number | null {
  const normalizedQuery = normalize(query);
  if (!normalizedQuery) return null;

  const normalizedText = normalize(fields.filter(Boolean).join(' '));
  if (!normalizedText) return null;
  if (normalizedText.includes(normalizedQuery)) return 1000;

  const textWords = [...new Set(normalizedText.split(' '))];
  let score = 0;

  for (const queryWord of normalizedQuery.split(' ')) {
    let bestWordScore = 0;
    for (const textWord of textWords) {
      bestWordScore = Math.max(bestWordScore, wordScore(queryWord, textWord));
    }
    if (bestWordScore === 0) return null;
    score += bestWordScore;
  }

  return score;
}

export function searchMatches(query: string, fields: Array<string | null | undefined>): boolean {
  return query.trim() === '' || searchScore(query, fields) !== null;
}
