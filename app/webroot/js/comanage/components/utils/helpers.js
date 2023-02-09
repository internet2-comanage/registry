/**
 * Construct human-readable string from language abbreviation code
 * BC-47 language tags (https://en.wikipedia.org/wiki/IETF_language_tag)
 * @param abbreviation   {string} Language Abbreviation
 */
const constructLanguageString = (abbreviation) => {
  const regionNameEngish = new Intl.DisplayNames(
    ['en'], {type: 'language'}
  );
  const regionNameLocale = new Intl.DisplayNames(
    [abbreviation], {type: 'language'}
  );

  if(regionNameEngish.of(abbreviation) === regionNameLocale.of(abbreviation)) {
    return regionNameEngish.of(abbreviation);
  }

  return `${regionNameEngish.of(abbreviation)} (${regionNameLocale.of(abbreviation)})`;
}

export {
  constructLanguageString
}