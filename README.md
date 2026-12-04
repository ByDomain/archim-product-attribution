# archim/product-attribution

The parties behind a product in [ArchIM](https://github.com/ByDomain/ArchIM): which manufacturer, brand owner, importer
or other party stands behind a product, and since when. It links two generic modules, Product and Party, without either
knowing the other: it keeps its own record of both from their public events.

## What it answers

- Which parties stand behind a product in a role (manufacturer, brand owner, importer), and when?
- Which products does a party stand behind?
- Which parties stand behind the components of a product, down to the last level of its composition?

## What it provides

- Links between a product and a party in a role, each with a validity, added and invalidated by command; event
  sourced.
- Policies on a new link, replaceable: the role is in the vocabulary, the party is known, the product is published over
  the whole validity, no duplicate link, a limit of parties per role.
- Its own record of Product's published and withdrawn definitions and compositions, and of Party's registrations, from
  their public events: idempotent and independent of the order of delivery.
- Read models of the links, and public events of an added and an invalidated link.

## Documentation

- [Product attribution in the target model][card]: model, published language and decisions.
- [Using a module][using-a-module]: wiring, database, processes and integration.
- [`archim/product-attribution-contract`][contract]: the JSON Schemas of its messages.
- Decision: [product attribution as a module of its own][adr-0021].

## License

Apache License 2.0: see the `LICENSE` file.

[using-a-module]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/engineering/using-a-module.md
[card]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/target-model/contexts/product-attribution.md
[contract]: https://github.com/ByDomain/ArchIM/tree/master/packages/product-attribution-contract
[adr-0021]: https://github.com/ByDomain/ArchIM/blob/master/docs/adr/0021-product-attribution-module.md
