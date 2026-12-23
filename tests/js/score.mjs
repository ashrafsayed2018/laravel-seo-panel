// Used by ScoringTest: prints the scores of a JSON file of inputs under both rulesets.
import { readFileSync } from 'node:fs'
import { analyze } from '../../resources/js/analyze.js'

const inputs = JSON.parse(readFileSync(process.argv[2]))
process.stdout.write(JSON.stringify(inputs.map((input) => ({ 1: analyze(input, 1), 2: analyze(input, 2) }))))
