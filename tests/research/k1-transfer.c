/* Compare decimal transfer text with binary32 storage bit pattern. */
#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

int main(void) {
    char row[256];
    unsigned count = 0;
    while (fgets(row, sizeof row, stdin)) {
        char *tab = strchr(row, '\t');
        unsigned b[4];
        if (!tab || sscanf(row, "%2x%2x%2x%2x", &b[0], &b[1], &b[2], &b[3]) != 4)
            return 1;
        uint32_t expected = (uint32_t)b[0] | ((uint32_t)b[1]<<8) | ((uint32_t)b[2]<<16) | ((uint32_t)b[3]<<24);
        float result = strtof(tab + 1, NULL);
        uint32_t actual;
        memcpy(&actual, &result, sizeof actual);
        if (expected != actual) {
            fprintf(stderr, "mismatch %08x %08x\n", expected, actual);
            return 2;
        }
        ++count;
    }
    printf("PASS %u staged-binary32 decimal transfer controls\n", count);
    return count == 0;
}
