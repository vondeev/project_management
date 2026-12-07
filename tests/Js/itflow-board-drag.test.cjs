const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../public/itflow/board.js'), 'utf8');
const sortableCode = source.slice(source.indexOf('initSortable = function () {'), source.indexOf('\nconfirmExportExcel = function () {'));

test('a newly created task remains in its destination after a successful drag', async () => {
    const columns = [{dataset: {status: 'todo'}}, {dataset: {status: 'in_progress'}}];
    const instances = [];
    const renders = [];
    const calls = [];
    const task = {id: '42', status: 'todo', assigneeId: '2', subtasks: []};
    const context = vm.createContext({
        tasks: [task], sortableInstances: [],
        document: {querySelectorAll: () => columns},
        Sortable: class {
            constructor(column, options) { this.column = column; this.options = options; instances.push(this); }
            destroy() { this.destroyed = true; }
        },
        itflowData: {canReadAllTasks: false},
        currentRole: 'tl',
        boardRequest: async (...args) => { calls.push(args); return {status: 'in_progress'}; },
        renderBoard: () => renders.push(task.status),
        renderSidebarProjectTree: () => {},
        showToast: () => assert.fail('No error toast expected'),
    });

    vm.runInContext(sortableCode, context);
    vm.runInContext('initSortable()', context);
    await instances[0].options.onEnd({item: {dataset: {id: '42'}}, to: columns[1]});

    assert.equal(task.status, 'in_progress');
    assert.deepEqual(renders, ['in_progress']);
    assert.equal(calls.length, 1);
    assert.equal(calls[0][0], '/tasks/42/status');
    assert.equal(instances.length, 4);
    assert.equal(instances[2].column, columns[0]);
    assert.equal(instances[3].column, columns[1]);
    assert.equal(instances[0].destroyed, true);
});
