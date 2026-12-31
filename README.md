# Books for Paymenter

Paymenter knows what came in. Books knows what is left. Write down what your hosting costs, and see the profit of each product and each node. Part of Bloxent, by Zrzur.

<!-- cover -->
![Books for Paymenter: see what is left over](art/cover.png)
<!-- /cover -->

## What it does

- **Profit**: what came in without the tax that is not yours, less the fees of the ways to pay, less your costs. For this month, the last one, the quarter or the year, month by month.
- **Each node by itself.** With [Bridge](https://github.com/bloxent/paymenter-bridge) or [Machines](https://github.com/bloxent/paymenter-machines) the shop knows where each server stands. So you see which node pays for itself, and how many more services it would take.
- **Each product by itself.** The cost of a node is shared by the products on it, by what they bring in. A cost can also belong to some products, or to the whole shop.
- **Costs with their bill**: a PDF or a photo beside each one, only for your team. A filter shows where one is missing.
- **What comes again writes itself**: rent, licences, wages. A year paid at once is spread over its months.
- **Tax by country and rate**, and the tax inside your costs.

## For the tax adviser

- **A table** with every movement: income, money given back, fees, costs.
- **One file** with the table and all bills of a time.
- **DATEV**: a booking batch in format 700, version 13, for SKR03 and SKR04. Every account number can be changed. It says in words what your tax adviser has to look at.
- **Lexware Office**, formerly lexoffice: paid bills with their PDF, and costs with their files, go there by themselves. When the line breaks in the middle, it looks first and never sends twice.
- **Closed months**: once your tax adviser has the files, nobody can change a cost in that time.

## How it counts

- Money counts on the day it moved. Two currencies are never added up.
- Credit is income on the day it is loaded. When it is used, it moves to the product and is not counted again.
- Paymenter only keeps how much was given back, not when. Books writes down the day from the moment it is installed. For older ones the day of the payment counts.
- It does not write a tax return. What belongs where is for your tax adviser to say.

<!-- pictures -->
## In pictures

### What is left at the end of a month

Money that came in, without the tax that is not yours, less fees and costs.

![The page that shows the profit of a shop](art/profit.webp)

### Which node pays for itself

Each server stands on a node, and each node costs something. Books puts both together.

![Income and costs of each node](art/nodes.webp)

### Everything you pay, with its bill

A PDF or a photo belongs to each cost. A list shows where one is still missing.

![The list of costs](art/costs.webp)

### What comes again writes itself

Rent, licences, wages: written once, there every month.

![Costs that come every month](art/again.webp)

### Ready for the tax adviser

One table, all bills in one file, a batch for DATEV, or straight to Lexware Office.

![The page with files for the tax adviser](art/adviser.webp)

<!-- /pictures -->

## Set it up

<!-- way -->
The short way is one press on our page [Bloxent](https://github.com/bloxent/paymenter-bloxent), or `blx shop install books` on the command line. By hand:
<!-- /way -->

1. Put the folder `BloxentBooks` into `extensions/Others` of your Paymenter.
2. Admin area, **Extensions**, install **Books**. If you run a small business without tax, turn off "I get the tax inside my costs back".
3. **Books, Every month**: write down what your nodes cost. Choose the node, and the page **Profit** does the rest.

For Lexware Office you need its public API and a key from its settings. The key is stored encrypted and never shown again. Loading credit is not sent, because it is no sale yet; the bill paid with it is. Bills with the tax of another country, or with a rate Lexware does not take, are not sent. They stand in a list with the reason.

The queue and the scheduler of Paymenter have to run, as for Paymenter itself. For the nodes of a panel, Bridge in the panel has to be 1.1.1 or newer.

## Tried, and not tried

Tried in Paymenter 1.6.3 with 197 checks: every way to split a bill, silence of the other side before and after it wrote something down, the last days of months, closed times, and who may see what. The names of the nodes came from a real panel. The file for DATEV was built from their description for developers and every column was checked against it.

Not tried: reading the file into a real DATEV, and a real account at Lexware Office. We tried that against a pretended one. Send your tax adviser one small month first.

## Tests

`tests/run.sh <container>` runs them in a local Paymenter in Docker. Never on a shop with customers.

Bloxent by Zrzur. See `LICENSE`.
