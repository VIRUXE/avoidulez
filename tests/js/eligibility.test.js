import test from 'node:test';
import assert from 'node:assert/strict';
import { check, fromText, ruleFor } from '../../resources/js/eligibility/check.js';

const at = (vehicle, fuel, year) => check({ vehicle, fuel, year }, 2026);

test('electric vehicles meet the standard whatever their age, without a year', () => {
    assert.equal(at('car', 'electric', '').verdict, 'clear');
    assert.equal(at('motorbike', 'electric', undefined).verdict, 'clear');
});

test('petrol cars and vans are clear from 2006, unsure from 2001, liable before', () => {
    for (const vehicle of ['car', 'van']) {
        assert.equal(at(vehicle, 'petrol', '2006').verdict, 'clear');
        assert.equal(at(vehicle, 'petrol', '2005').verdict, 'unsure');
        assert.equal(at(vehicle, 'petrol', '2001').verdict, 'unsure');
        assert.equal(at(vehicle, 'petrol', '2000').verdict, 'liable');
    }
});

test('diesel cars are clear from 2016; 2014 and 2015 depend on the car', () => {
    assert.equal(at('car', 'diesel', '2016').verdict, 'clear');
    assert.equal(at('car', 'diesel', '2015').verdict, 'unsure');
    assert.equal(at('car', 'diesel', '2014').verdict, 'unsure');
    assert.equal(at('car', 'diesel', '2013').verdict, 'liable');
});

test('diesel vans start a year after diesel cars', () => {
    assert.equal(at('van', 'diesel', '2017').verdict, 'clear');
    assert.equal(at('van', 'diesel', '2016').verdict, 'unsure');
    assert.equal(at('van', 'diesel', '2014').verdict, 'liable');
});

test('motorbikes are clear from 2008, whatever the fuel', () => {
    assert.equal(at('motorbike', 'petrol', '2008').verdict, 'clear');
    assert.equal(at('motorbike', 'petrol', '2007').verdict, 'unsure');
    assert.equal(at('motorbike', 'diesel', '2005').verdict, 'liable');
});

test('vehicles 40 or more years old are flagged for the historic tax class', () => {
    assert.equal(at('car', 'petrol', '1986').historic, true);
    assert.equal(at('car', 'petrol', '1987').historic, false);
});

test('the year is checked, field by field', () => {
    assert.deepEqual([at('', 'petrol', '2009').field, at('car', '', '2009').field], ['vehicle', 'fuel']);
    assert.match(at('car', 'petrol', '').error, /Enter the year/);
    assert.match(at('car', 'petrol', '09').error, /4 numbers/);
    assert.match(at('car', 'petrol', '2031').error, /between 1900 and 2026/);
    assert.equal(at('car', 'petrol', ' 2009 ').verdict, 'clear');
});

test('the start date reads as a year, or a month and year', () => {
    assert.equal(fromText(ruleFor('car', 'petrol')), '2006');
    assert.equal(fromText(ruleFor('car', 'diesel')), 'September 2015');
    assert.equal(fromText(ruleFor('motorbike', 'petrol')), 'July 2007');
});
